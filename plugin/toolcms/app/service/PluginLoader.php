<?php

namespace plugin\toolcms\app\service;

/**
 * TOOLCMS 专属插件加载器
 *
 * 插件只属于 TOOLCMS：目录放在 plugin/toolcms/plugins/{name}/，
 * 不会像 Webman 插件那样被 config/plugin 扫描注册，也不会影响站点里的其它插件。
 *
 * 目录结构：
 *   plugin/toolcms/plugins/{name}/
 *     plugin.php              插件清单（必填）
 *     Plugin.php              插件类：boot()/install()/uninstall()，以及钩子方法（可选）
 *     install.sql             安装数据表（可选）
 *     uninstall.sql           卸载数据表（可选）
 *     routes.php              前台路由（可选，重载 webman 后生效）
 *     admin/view/{view}.blade.php   后台自定义页面（可选）
 *     admin/view/settings.blade.php 插件设置页（声明 settings 时必填）
 *
 * 状态文件：plugin/toolcms/config/plugins.json
 *   {"state": {"seo_tools": {"enabled": true, "installed": true, ...}},
 *    "settings": {"seo_tools": {"default_keywords": "..."}}}
 *
 * 这里只负责「发现 / 状态 / 设置 / 钩子加载」，具体安装、菜单挂载、卸载在
 * app/admin/service/PluginService.php 里做，前台请求不会加载后台服务。
 */
class PluginLoader
{
    /**
     * 插件目录名规则：小写字母开头，2-30 位
     */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,29}$/';

    /**
     * 状态缓存
     * @var array|null
     */
    protected static ?array $stateCache = null;

    /**
     * 状态缓存对应的文件指纹（mtime:size:md5，不能用秒级 mtime：
     * 同一秒内两次写入 mtime 不变，worker 会继续用旧缓存，随后保存设置时
     * 把期间新装的插件整条写没 —— 现象是「后台有、前台不生效」）
     * @var string
     */
    protected static string $stateCacheStamp = '';

    /**
     * 清单缓存
     * @var array
     */
    protected static array $manifestCache = [];

    /**
     * 清单缓存对应的状态 + 目录 mtime
     * @var string
     */
    protected static string $manifestCacheStamp = '';

    /**
     * 清单戳上次计算时间（秒级节流）
     *
     * 清单戳要 stat 每个 plugin.php，Windows 上一次 5ms+ 起步。
     * 常驻内存下每个请求可能读十几次设置，不节流就等于把开销放大十几倍，
     * 所以同一秒内只重新计算一次：配置改动最多延迟 1 秒生效。
     * @var float
     */
    protected static float $stampCheckedAt = 0.0;

    /**
     * 设置合并结果缓存：[插件名 => 设置数组]，归属的清单戳见 $settingsCacheStamp
     * @var array<string, array>
     */
    protected static array $settingsCache = [];

    /**
     * 设置缓存对应的清单戳
     * @var string
     */
    protected static string $settingsCacheStamp = '';

    /**
     * 插件根目录
     * @return string
     */
    public static function pluginsPath(): string
    {
        return base_path() . '/plugin/toolcms/plugins';
    }

    /**
     * 单个插件目录
     * @param string $name
     * @return string
     */
    public static function pluginPath(string $name = ''): string
    {
        $root = self::pluginsPath();
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * 状态文件
     * @return string
     */
    public static function stateFile(): string
    {
        return base_path() . '/plugin/toolcms/config/plugins.json';
    }

    /**
     * 状态文件指纹（mtime:size:md5），不存在时为 '0'
     * @return string
     */
    public static function stateMtime(): string
    {
        $file = self::stateFile();
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return '0';
        }
        return (int)filemtime($file) . ':' . (int)filesize($file) . ':' . (string)md5_file($file);
    }

    /**
     * 清空进程内缓存（上传/删除插件目录后调用）
     * @return void
     */
    public static function flush(): void
    {
        self::$stateCache = null;
        self::$stateCacheStamp = '';
        self::$manifestCache = [];
        self::$manifestCacheStamp = '';
        self::$stampCheckedAt = 0.0;
        self::$settingsCache = [];
        self::$settingsCacheStamp = '';
    }

    /**
     * 插件目录名是否合法
     * @param string $name
     * @return bool
     */
    public static function isValidName(string $name): bool
    {
        return $name !== '' && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * 完整状态（未安装过插件时为空结构）
     * @return array{state: array, settings: array}
     */
    public static function state(): array
    {
        $stamp = self::stateMtime();
        if (self::$stateCache !== null && self::$stateCacheStamp === $stamp) {
            return self::$stateCache;
        }
        $state = ['state' => [], 'settings' => []];
        $file = self::stateFile();
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) {
                $state['state'] = is_array($data['state'] ?? null) ? $data['state'] : [];
                $state['settings'] = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            }
        }
        self::$stateCache = $state;
        self::$stateCacheStamp = $stamp;
        return $state;
    }

    /**
     * 写入状态文件（先写临时文件再替换，避免并发读到半个 JSON）
     *
     * 一律以磁盘上的最新内容为底、用调用方的条目覆盖同名项：worker 是常驻进程，
     * 调用方手里的 state 可能来自几秒前的缓存，整体覆盖会把期间新装的插件
     * （或刚保存的设置）整条抹掉，现象就是「后台显示已启用、前台完全不生效」。
     * 真正要删条目（卸载）走 forget()，不要靠覆盖。
     *
     * @param array $state
     * @return bool
     */
    public static function saveState(array $state): bool
    {
        return self::writeState($state['state'] ?? [], $state['settings'] ?? []);
    }

    /**
     * 删除某个插件的状态与设置（卸载专用）。
     * @param string $name
     * @return bool
     */
    public static function forget(string $name): bool
    {
        return self::writeState([], [], $name);
    }

    /**
     * @param array $state
     * @param array $settings
     * @param string $remove 要删除的插件名
     * @return bool
     */
    protected static function writeState(array $state, array $settings, string $remove = ''): bool
    {
        $file = self::stateFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        $final = ['state' => [], 'settings' => []];
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) {
                $final['state'] = is_array($data['state'] ?? null) ? $data['state'] : [];
                $final['settings'] = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            }
        }
        $diskState = $final['state'];
        foreach ($state as $name => $value) {
            $final['state'][$name] = $value;
        }
        foreach ($settings as $name => $value) {
            $final['settings'][$name] = $value;
        }
        if ($remove !== '') {
            unset($final['state'][$remove], $final['settings'][$remove]);
        }

        // 覆盖会把磁盘上多出来的条目写没，这里留一条记录，便于以后排查是谁干的
        $dropped = array_diff(array_keys($diskState), array_keys($final['state']));
        if ($dropped) {
            $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);
            $chain = [];
            foreach ($backtrace as $frame) {
                if (!empty($frame['class'])) {
                    $chain[] = $frame['class'] . '::' . ($frame['function'] ?? '') ;
                } elseif (!empty($frame['function'])) {
                    $chain[] = $frame['function'];
                }
            }
            @file_put_contents(
                runtime_path() . '/logs/plugins-state.log',
                date('Y-m-d H:i:s') . ' 移除 ' . implode(',', $dropped) . ' <- ' . implode(' <- ', $chain) . PHP_EOL,
                FILE_APPEND
            );
        }

        $json = json_encode([
            'state' => $final['state'],
            'settings' => $final['settings'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return false;
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $json) === false) {
            return false;
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        clearstatcache(true, $file);
        self::$stateCache = null;
        self::$stateCacheStamp = '';
        self::$manifestCacheStamp = '';
        self::$stampCheckedAt = 0.0;
        self::$settingsCache = [];
        self::$settingsCacheStamp = '';
        return true;
    }

    /**
     * 全部可用插件清单：[目录名 => 清单]
     * @return array<string, array>
     */
    public static function manifests(): array
    {
        $dir = self::pluginsPath();
        // 只清这个目录的 stat 缓存，别用无参 clearstatcache()：后者会把整个
        // 进程的 stat 缓存全部作废，接下来的模板/静态文件判断又要重新走磁盘
        clearstatcache(true, $dir);
        $stamp = self::manifestStamp($dir);
        if (self::$manifestCacheStamp === $stamp) {
            return self::$manifestCache;
        }
        self::$manifestCacheStamp = $stamp;
        $list = [];
        if (is_dir($dir)) {
            foreach ((array)scandir($dir) as $name) {
                if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
                    continue;
                }
                if (!self::isValidName($name)) {
                    continue;
                }
                $manifest = self::readManifest($name);
                if ($manifest !== null) {
                    $list[$name] = $manifest;
                }
            }
        }
        self::$manifestCache = $list;
        return $list;
    }

    /**
     * 清单缓存戳：状态文件 mtime + 插件目录 mtime + 每个 plugin.php 的 mtime
     *
     * 只算前两项的话，改 plugin.php 内容既不会改状态文件、也不会改目录 mtime，
     * 戳就一直不变，常驻内存下会永远返回旧清单，改清单等于没改。
     * @param string $dir
     * @return string
     */
    protected static function manifestStamp(string $dir): string
    {
        // 一秒内重复调用直接复用上次结果，避免每个请求把 20 多个 plugin.php 全部 stat 一遍
        $now = microtime(true);
        if (self::$manifestCacheStamp !== '' && ($now - self::$stampCheckedAt) < 1.0) {
            return self::$manifestCacheStamp;
        }
        self::$stampCheckedAt = $now;

        $parts = [
            'state' => (string)self::stateMtime(),
            'dir' => is_dir($dir) ? (string)(int)filemtime($dir) : '0',
        ];
        if (is_dir($dir)) {
            foreach ((array)scandir($dir) as $name) {
                if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
                    continue;
                }
                if (!self::isValidName($name)) {
                    continue;
                }
                $file = $dir . '/' . $name . '/plugin.php';
                // mtime 只有秒级精度，同一秒内改写会漏判，所以带上文件大小
                $parts[$name] = is_file($file)
                    ? (int)filemtime($file) . '.' . (int)filesize($file)
                    : '0';
            }
        }
        return implode('|', $parts);
    }

    /**
     * 单个插件清单
     * @param string $name
     * @return array|null
     */
    public static function manifest(string $name): ?array
    {
        if (!self::isValidName($name)) {
            return null;
        }
        return self::manifests()[$name] ?? null;
    }

    /**
     * 已启用插件清单（前台钩子只加载这些）
     * @return array<string, array>
     */
    public static function enabledManifests(): array
    {
        $state = self::state();
        $result = [];
        foreach (self::manifests() as $name => $manifest) {
            if (!empty($state['state'][$name]['enabled'])) {
                $result[$name] = $manifest;
            }
        }
        return $result;
    }

    /**
     * 是否已启用
     * @param string $name
     * @return bool
     */
    public static function isEnabled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['enabled']);
    }

    /**
     * 是否已安装（执行过安装脚本 / 建过表）
     * @param string $name
     * @return bool
     */
    public static function isInstalled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['installed']);
    }

    /**
     * 插件设置：清单默认值 + 后台保存值
     * @param string $name
     * @return array
     */
    public static function settings(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [];
        }
        // 同一个清单戳下，合并结果不会变，缓存下来
        if (self::$settingsCacheStamp !== self::$manifestCacheStamp) {
            self::$settingsCache = [];
            self::$settingsCacheStamp = self::$manifestCacheStamp;
        }
        if (isset(self::$settingsCache[$name])) {
            return self::$settingsCache[$name];
        }
        $values = [];
        foreach ((array)($manifest['settings'] ?? []) as $field) {
            if (!is_array($field) || empty($field['key'])) {
                continue;
            }
            $values[$field['key']] = $field['default'] ?? '';
        }
        $saved = (array)(self::state()['settings'][$name] ?? []);
        foreach ($saved as $key => $value) {
            if (array_key_exists($key, $values)) {
                $values[$key] = $value;
            }
        }
        return self::$settingsCache[$name] = $values;
    }

    /**
     * 保存单个插件的设置
     * @param string $name
     * @param array $values
     * @return bool
     */
    public static function saveSettings(string $name, array $values): bool
    {
        $state = self::state();
        $state['settings'][$name] = $values;
        return self::saveState($state);
    }

    /**
     * 清单默认值
     * @return array
     */
    public static function defaults(): array
    {
        return [
            'name' => '',
            'title' => '',
            'description' => '',
            'author' => '',
            'version' => '0.0.0',
            'plugin' => '',
            'icon' => 'layui-icon-app',
            'hooks' => [],
            'admin' => [],
            'settings' => [],
            'install_sql' => 'install.sql',
            'uninstall_sql' => 'uninstall.sql',
            'routes' => 'routes.php',
        ];
    }

    /**
     * 读取 plugin.php，异常与非法清单都返回 null
     * @param string $name
     * @return array|null
     */
    protected static function readManifest(string $name): ?array
    {
        $file = self::pluginPath($name) . '/plugin.php';
        if (!is_file($file)) {
            return null;
        }
        try {
            $manifest = include $file;
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($manifest)) {
            return null;
        }
        $manifest = array_merge(self::defaults(), $manifest);
        $manifest['name'] = $name;
        $manifest['title'] = (string)$manifest['title'] ?: $name;
        $manifest['version'] = (string)$manifest['version'];
        $manifest['admin'] = is_array($manifest['admin']) ? array_values($manifest['admin']) : [];
        $manifest['settings'] = is_array($manifest['settings']) ? array_values($manifest['settings']) : [];
        $manifest['hooks'] = is_array($manifest['hooks']) ? $manifest['hooks'] : [];
        return $manifest;
    }
}
