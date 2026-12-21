<?php

namespace plugin\toolcms\app\admin\service;

use support\Db;
use Throwable;
use plugin\toolcms\app\service\PluginLoader;

/**
 * TOOLCMS 本地应用注册表。
 *
 * 应用是 plugin/{name} 下与 toolcms 同级的独立 Webman 应用，不是 TOOLCMS 插件，
 * 也不依赖官方 webman-admin。TOOLCMS 只负责三件事：
 *   1. 扫描本地应用目录并读取 toolcms.php 清单；
 *   2. 在 TOOLCMS 主库执行应用自带的安装脚本；
 *   3. 把应用的 config/menu.php 挂到 TOOLCMS 左侧导航。
 *
 * 状态保存在 plugin/toolcms/config/apps.json，和 TOOLCMS 插件状态文件分开。
 */
class LocalApps
{
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,29}$/';

    protected const PROTECTED = ['toolcms', 'plugin_market'];

    protected static ?array $stateCache = null;

    protected static ?string $stateCacheStamp = null;

    /** 应用清单（config/app.php + toolcms.php + menu.php）进程级缓存；清单变更后需重启 webman 生效 */
    protected static ?array $manifestCache = null;

    /** 上一次校验 apps.json 指纹的时间戳（秒，浮点） */
    protected static float $stateCheckedAt = 0.0;

    public static function root(): string
    {
        return base_path() . '/plugin';
    }

    public static function stateFile(): string
    {
        return base_path() . '/plugin/toolcms/config/apps.json';
    }

    public static function isValidName(string $name): bool
    {
        return $name !== ''
            && preg_match(self::NAME_PATTERN, $name) === 1
            && !in_array($name, self::PROTECTED, true);
    }

    public static function state(): array
    {
        // 前台页面（尤其是成百上千个内链的列表页）会反复问「当前是不是主应用」，
        // 每次都 clearstatcache+filemtime+filesize+md5_file 太贵。这里给指纹校验加一个
        // 很短的节流窗口：0.3 秒内直接复用上一次结果，启停/设主应用最多延迟 0.3 秒生效。
        if (self::$stateCache !== null && (microtime(true) - self::$stateCheckedAt) < 0.3) {
            return self::$stateCache;
        }

        $file = self::stateFile();
        clearstatcache(true, $file);
        self::$stateCheckedAt = microtime(true);
        $stamp = '0';
        if (is_file($file)) {
            // 秒级 mtime 不够：同一秒内 true→false 时 mtime 和文件大小都可能不变。
            // apps.json 很小，带上内容摘要，保证多 worker 下启停状态立即生效。
            $stamp = (int)filemtime($file) . ':' . (int)filesize($file) . ':' . (string)md5_file($file);
        }
        if (self::$stateCache !== null && self::$stateCacheStamp === $stamp) {
            return self::$stateCache;
        }

        $state = ['state' => [], 'root_app' => '', 'updated_at' => ''];
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) {
                $state['state'] = is_array($data['state'] ?? null) ? $data['state'] : [];
                $state['root_app'] = (string)($data['root_app'] ?? '');
                $state['updated_at'] = (string)($data['updated_at'] ?? '');
            }
        }

        self::$stateCache = $state;
        self::$stateCacheStamp = $stamp;
        return $state;
    }

    public static function saveState(array $state): bool
    {
        $file = self::stateFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        $state['updated_at'] = date('Y-m-d H:i:s');
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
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
        self::$stateCacheStamp = null;
        return true;
    }

    /**
     * 应用启停后让整页缓存整体失效，避免停用后仍命中旧的 200 页面。
     * optimized 插件未安装/未启用时静默跳过，不把本地应用市场绑死在缓存插件上。
     */
    protected static function flushPageCache(): void
    {
        $class = 'plugin\\toolcms\\plugins\\optimized\\PageCache';
        if (!class_exists($class) || !method_exists($class, 'purge')) {
            return;
        }
        try {
            $class::purge();
        } catch (Throwable $e) {
            // 缓存清理失败不能影响应用启停本身
        }
    }

    /**
     * 本地应用清单。只扫描 plugin 根目录，不递归 TOOLCMS 自己的 plugins。
     *
     * @return array<string, array>
     */
    public static function all(): array
    {
        $root = self::root();
        clearstatcache(true, $root);
        $items = [];
        foreach ((array)scandir($root) as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
                continue;
            }
            if (!self::isValidName($name)) {
                continue;
            }
            if (!is_dir($root . '/' . $name)) {
                continue;
            }
            $manifest = self::manifest($name);
            if ($manifest === null) {
                continue;
            }
            $items[$name] = $manifest;
        }
        ksort($items);
        return $items;
    }

    public static function manifest(string $name): ?array
    {
        if (self::$manifestCache !== null && array_key_exists($name, self::$manifestCache)) {
            return self::$manifestCache[$name];
        }

        $out = null;
        if (self::isValidName($name)) {
            $path = self::root() . '/' . $name;
            if (is_dir($path)) {
                $meta = [];
                if (is_file($path . '/config/app.php')) {
                    try {
                        $meta = include $path . '/config/app.php';
                    } catch (Throwable $e) {
                        $meta = [];
                    }
                }
                if (!is_array($meta)) {
                    $meta = [];
                }

                $manifest = [];
                if (is_file($path . '/toolcms.php')) {
                    try {
                        $manifest = include $path . '/toolcms.php';
                    } catch (Throwable $e) {
                        $manifest = null;
                    }
                }
                if (is_array($manifest)) {
                    // 没有 toolcms.php 时，只有同时具备 app/ 与 config/app.php 才视为本地应用。
                    $valid = $manifest || (is_file($path . '/config/app.php') && is_dir($path . '/app'));
                    if ($valid) {
                        $manifest = array_merge([
                            'name' => $name,
                            'title' => (string)($meta['name'] ?? $name),
                            'description' => (string)($meta['description'] ?? ''),
                            'author' => (string)($meta['author'] ?? ''),
                            'version' => (string)($meta['version'] ?? ''),
                            'icon' => 'layui-icon-app',
                            'installer' => 'sql',
                            'install_sql' => 'install.sql',
                            'uninstall_sql' => 'uninstall.sql',
                            'menu_file' => 'config/menu.php',
                            'menu' => [],
                            'admin_prefix' => '/app/' . $name . '/admin',
                            // 固定二级目录前缀：未担任主应用时前台挂在该目录下，如 /age、/weather。
                            // 缺省时按目录名去掉 tool_ 前缀推导，如 tool_age -> /age。
                            'front_prefix' => '',
                        ], $manifest);

                        $manifest['name'] = $name;
                        $manifest['title'] = (string)$manifest['title'] ?: $name;
                        $manifest['menu'] = self::readMenu($path, $manifest);
                        $out = $manifest;
                    }
                }
            }
        }

        self::$manifestCache[$name] = $out;
        return $out;
    }

    public static function info(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [];
        }

        $state = self::state();
        $entry = (array)($state['state'][$name] ?? []);
        $path = self::root() . '/' . $name;
        $installSql = $path . '/' . ((string)$manifest['install_sql'] ?: 'install.sql');

        $status = 'not_installed';
        if (!empty($entry['installed'])) {
            $status = !empty($entry['enabled']) ? 'enabled' : 'disabled';
        }

        return [
            'name' => $name,
            'title' => (string)$manifest['title'],
            'description' => (string)$manifest['description'],
            'author' => (string)$manifest['author'],
            'version' => (string)$manifest['version'],
            'icon' => (string)$manifest['icon'],
            'status' => $status,
            'installed' => !empty($entry['installed']),
            'enabled' => !empty($entry['enabled']),
            'installed_at' => (string)($entry['installed_at'] ?? ''),
            'menu_count' => self::menuCount((array)$manifest['menu']),
            'tables' => self::tablesFromSql($installSql),
            'has_install_sql' => is_file($installSql),
            'installer' => (string)$manifest['installer'],
            'rootable' => !empty($entry['enabled']),
            'is_root' => self::isRootApp($name),
            'protected' => in_array($name, self::PROTECTED, true),
        ];
    }

    /**
     * 安装：执行应用安装 SQL 或 api/Install.php，数据统一落在 TOOLCMS 主库。
     *
     * @return array{0: bool, 1: string}
     */
    public static function install(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用目录不存在或缺少 toolcms.php / config/app.php'];
        }
        if (!empty(self::state()['state'][$name]['installed'])) {
            return [true, '应用已安装'];
        }

        $path = self::root() . '/' . $name;
        $version = (string)$manifest['version'];
        $installer = (string)($manifest['installer'] ?: 'sql');

        try {
            if ($installer === 'php') {
                $class = '\\plugin\\' . $name . '\\api\\Install';
                if (!class_exists($class) || !method_exists($class, 'install')) {
                    return [false, '清单声明 installer=php，但 api/Install.php 缺少 install 方法'];
                }
                $level = ob_get_level();
                ob_start();
                try {
                    $class::install($version);
                } finally {
                    while (ob_get_level() > $level) {
                        @ob_end_clean();
                    }
                }
            } else {
                $sqlFile = $path . '/' . ((string)$manifest['install_sql'] ?: 'install.sql');
                if (is_file($sqlFile)) {
                    self::runSqlFile($sqlFile);
                }
            }
        } catch (Throwable $e) {
            return [false, '安装失败：' . $e->getMessage()];
        }

        $state = self::state();
        $state['state'][$name] = [
            'installed' => true,
            'enabled' => true,
            'installed_at' => date('Y-m-d H:i:s'),
            'version' => $version,
        ];
        if (!self::saveState($state)) {
            return [false, '写入 plugin/toolcms/config/apps.json 失败，请检查目录权限'];
        }

        self::flushPageCache();

        return [true, '已安装并启用「' . $manifest['title'] . '」'];
    }

    /**
     * @return array{0: bool, 1: string}
     */
    public static function enable(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用不存在'];
        }

        $state = self::state();
        if (empty($state['state'][$name]['installed'])) {
            return self::install($name);
        }

        $state['state'][$name]['enabled'] = true;
        if (!self::saveState($state)) {
            return [false, '写入 apps.json 失败'];
        }

        self::flushPageCache();

        return [true, '已启用「' . $manifest['title'] . '」'];
    }

    /**
     * @return array{0: bool, 1: string}
     */
    public static function disable(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用不存在'];
        }
        if (empty(self::state()['state'][$name]['enabled'])) {
            return [false, '应用当前没有启用'];
        }

        $state = self::state();
        $state['state'][$name]['enabled'] = false;
        if (!self::saveState($state)) {
            return [false, '写入 apps.json 失败'];
        }

        self::flushPageCache();

        return [true, '已停用「' . $manifest['title'] . '」，数据与代码保留'];
    }

    /**
     * 卸载：停用、移除菜单登记，并删除应用数据表；代码目录保留。
     *
     * @return array{0: bool, 1: string}
     */
    public static function uninstall(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用不存在'];
        }

        $path = self::root() . '/' . $name;
        try {
            [$dropped, $skipped] = self::dropAppTables($path, $manifest);
        } catch (Throwable $e) {
            return [false, '卸载失败，删除数据表时出错：' . $e->getMessage()];
        }

        $state = self::state();
        unset($state['state'][$name]);
        if ($state['root_app'] === $name) {
            $state['root_app'] = '';
        }
        if (!self::saveState($state)) {
            return [false, '数据表已删除，但写入 apps.json 失败'];
        }

        self::flushPageCache();

        $message = '已卸载「' . $manifest['title'] . '」，删除 ' . $dropped . ' 张数据表，代码目录保留';
        if ($skipped) {
            $message .= '；跳过受保护表：' . implode('、', $skipped);
        }
        return [true, $message];
    }

    /**
     * 删除应用：删除数据表、登记信息，并永久删除整个应用目录。
     *
     * @return array{0: bool, 1: string}
     */
    public static function destroy(string $name): array
    {
        if (!self::isValidName($name)) {
            return [false, '应用名不合法或属于受保护目录'];
        }
        $root = realpath(self::root());
        $path = realpath(self::root() . '/' . $name);
        if ($root === false || $path === false || !is_dir($path)) {
            return [false, '应用目录不存在'];
        }
        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($path, $rootPrefix) || dirname($path) !== rtrim($root, DIRECTORY_SEPARATOR)) {
            return [false, '应用目录不在 plugin 根目录下，已拒绝删除'];
        }

        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用目录缺少 toolcms.php / config/app.php，已拒绝删除'];
        }

        try {
            [$dropped, $skipped] = self::dropAppTables($path, $manifest);
        } catch (Throwable $e) {
            return [false, '删除失败，删除数据表时出错：' . $e->getMessage()];
        }

        $state = self::state();
        unset($state['state'][$name]);
        if ($state['root_app'] === $name) {
            $state['root_app'] = '';
        }
        if (!self::saveState($state)) {
            return [false, '数据表已删除，但写入 apps.json 失败'];
        }

        try {
            self::removeDirectory($path);
        } catch (Throwable $e) {
            self::flushPageCache();
            return [false, '登记和数据表已删除，但应用目录删除失败：' . $e->getMessage()];
        }

        [$runtimeRemoved, $runtimeFailed] = self::removeRuntimeArtifacts($name);
        self::flushPageCache();

        $message = '已删除「' . $manifest['title'] . '」，删除 ' . $dropped . ' 张数据表、应用目录和 ' . $runtimeRemoved . ' 个运行时文件';
        if ($skipped) {
            $message .= '；跳过受保护表：' . implode('、', $skipped);
        }
        if ($runtimeFailed) {
            $message .= '；以下运行时文件删除失败：' . implode('、', $runtimeFailed);
        }
        return [true, $message];
    }

    /**
     * TOOLCMS 左侧导航的应用分组。
     *
     * @return array<int, array>
     */
    public static function menuGroups(): array
    {
        // 「本地应用」插件停用后，应用本身的数据和前台路由保留，
        // 但本地应用不再由 TOOLCMS 统一管理，左侧不再挂载它们的菜单。
        if (!PluginLoader::isEnabled('plugin_market')) {
            return [];
        }

        $groups = [];
        $state = self::state()['state'];
        foreach (self::all() as $name => $manifest) {
            if (empty($state[$name]['installed']) || empty($state[$name]['enabled'])) {
                continue;
            }
            foreach ((array)$manifest['menu'] as $item) {
                $node = self::normalizeMenu($name, (array)$item, $name);
                if ($node !== null) {
                    $groups[] = $node;
                }
            }
        }
        return $groups;
    }

    public static function isInstalled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['installed']);
    }

    public static function isEnabled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['enabled']);
    }

    /**
     * 主应用：当前占用根目录 `/` 的本地应用。
     *
     * 只有清单里声明了 front_root = true 的应用才有资格；应用被停用、卸载或删除后
     * 主应用自动失效，根目录交还给 TOOLCMS 自身首页，不需要额外清理状态。
     */
    public static function rootApp(): string
    {
        $name = (string)(self::state()['root_app'] ?? '');
        if ($name === '' || !self::isValidName($name) || !self::isEnabled($name)) {
            return '';
        }
        if (self::manifest($name) === null) {
            return '';
        }
        return $name;
    }

    public static function isRootApp(string $name): bool
    {
        return $name !== '' && self::rootApp() === $name;
    }

    /**
     * 应用固定二级目录前缀，如 /age、/weather。
     *
     * 清单可在 toolcms.php 里用 front_prefix 显式声明；缺省时按目录名去掉 tool_ 前缀推导。
     */
    public static function appPrefix(string $name): string
    {
        $manifest = self::manifest($name);
        $prefix = trim((string)($manifest['front_prefix'] ?? ''), '/');
        if ($prefix === '') {
            $prefix = str_starts_with($name, 'tool_') ? substr($name, 5) : $name;
        }
        return '/' . ltrim($prefix, '/');
    }

    /**
     * 前台挂载前缀：被设为主应用返回 ''（占用根目录 /），否则返回固定二级目录前缀。
     *
     * 各应用的路由注册与站内链接、静态资源都走这个解析器，保证「主应用挂根、其余二级目录」一致。
     */
    public static function appBase(string $name): string
    {
        return self::isRootApp($name) ? '' : self::appPrefix($name);
    }

    /**
     * 指定主应用。同一时刻只有一个应用占用根目录，重复设置即自动替换。
     *
     * @return array{0: bool, 1: string}
     */
    public static function setRootApp(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [false, '应用不存在'];
        }
        if (!self::isEnabled($name)) {
            return [false, '请先启用「' . $manifest['title'] . '」，再设为主应用'];
        }

        $state = self::state();
        if ((string)$state['root_app'] === $name) {
            return [true, '「' . $manifest['title'] . '」已经是主应用'];
        }
        $state['root_app'] = $name;
        if (!self::saveState($state)) {
            return [false, '写入 apps.json 失败'];
        }

        self::flushPageCache();

        return [true, '已将「' . $manifest['title'] . '」设为主应用，重启 Webman 后由它接管根目录 /'];
    }

    /**
     * 取消主应用：根目录交还给 TOOLCMS 首页，原应用退回二级目录。
     *
     * @return array{0: bool, 1: string}
     */
    public static function clearRootApp(): array
    {
        $state = self::state();
        if ((string)$state['root_app'] === '') {
            return [true, '当前没有设置主应用'];
        }
        $state['root_app'] = '';
        if (!self::saveState($state)) {
            return [false, '写入 apps.json 失败'];
        }

        self::flushPageCache();

        return [true, '已取消主应用，重启 Webman 后根目录 / 交还 TOOLCMS 首页'];
    }

    protected static function readMenu(string $path, array $manifest): array
    {
        if (!empty($manifest['menu']) && is_array($manifest['menu'])) {
            return array_values($manifest['menu']);
        }

        $file = (string)($manifest['menu_file'] ?? '');
        if ($file === '') {
            return [];
        }
        $menuFile = str_starts_with($file, '/') ? $file : $path . '/' . $file;
        if (!is_file($menuFile)) {
            return [];
        }
        try {
            $menu = include $menuFile;
        } catch (Throwable $e) {
            return [];
        }
        return is_array($menu) ? array_values($menu) : [];
    }

    protected static function normalizeMenu(string $app, array $item, string $fallbackKey): ?array
    {
        $title = trim((string)($item['title'] ?? ''));
        if ($title === '') {
            return null;
        }

        $rawKey = trim((string)($item['key'] ?? ''));
        $key = 'app.' . $app . '.' . ($rawKey !== '' ? self::keyPart($rawKey) : self::keyPart($fallbackKey . '.' . $title));

        $href = trim((string)($item['href'] ?? ''));
        if ($href !== '') {
            $href = preg_replace('#^/app/admin/' . preg_quote($app, '#') . '/#', '/app/' . $app . '/admin/', $href);
        }

        $children = [];
        foreach ((array)($item['children'] ?? []) as $child) {
            if (!is_array($child)) {
                continue;
            }
            $node = self::normalizeMenu($app, $child, $fallbackKey . '.' . ($child['key'] ?? 'item'));
            if ($node !== null) {
                $children[] = $node;
            }
        }

        if ($href === '' && !$children) {
            return null;
        }

        $result = [
            'title' => $title,
            'key' => $key,
            'icon' => (string)($item['icon'] ?? 'layui-icon-app'),
            'permission' => 'system.plugin',
            'href' => $href,
        ];
        if ($children) {
            $result['children'] = $children;
        }
        if (isset($item['weight'])) {
            $result['sort'] = (int)$item['weight'];
        }
        return $result;
    }

    protected static function keyPart(string $key): string
    {
        $key = preg_replace('/[^a-zA-Z0-9_.-]+/', '_', $key);
        $key = trim((string)$key, '_.-');
        return $key !== '' ? $key : substr(md5($key), 0, 8);
    }

    protected static function menuCount(array $items): int
    {
        $count = 0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $count++;
            $count += self::menuCount((array)($item['children'] ?? []));
        }
        return $count;
    }

    /**
     * 删除应用清单声明的数据表。
     *
     * 先执行可选的 uninstall.sql，再兜底删除 install.sql 中声明、且仍然存在的表。
     * 核心 TOOLCMS 表一律跳过，避免应用脚本误声明后把主站数据删掉。
     *
     * @return array{0: int, 1: array<int, string>}
     */
    protected static function dropAppTables(string $path, array $manifest): array
    {
        $uninstallSql = $path . '/' . ((string)($manifest['uninstall_sql'] ?? '') ?: 'uninstall.sql');
        if (is_file($uninstallSql)) {
            self::runSqlFile($uninstallSql);
        }

        $installSql = $path . '/' . ((string)($manifest['install_sql'] ?? '') ?: 'install.sql');
        $tables = self::tablesFromSql($installSql);
        $dropped = 0;
        $skipped = [];
        foreach ($tables as $table) {
            if (preg_match('/^[a-zA-Z0-9_]+$/', $table) !== 1) {
                $skipped[] = $table;
                continue;
            }
            if (str_starts_with($table, 'toolcms_')) {
                $skipped[] = $table;
                continue;
            }
            $schema = Db::connection('mysql')->getSchemaBuilder();
            if (!$schema->hasTable($table)) {
                continue;
            }
            Db::connection('mysql')->statement('DROP TABLE IF EXISTS `' . $table . '`');
            $dropped++;
        }
        return [$dropped, $skipped];
    }

    /**
     * 删除应用目录后留下的缓存、上传临时目录等运行时文件。
     * 约定放在 runtime/{name}、runtime/{name}-*、runtime/{name}.* 下。
     *
     * @return array{0: int, 1: array<int, string>}
     */
    protected static function removeRuntimeArtifacts(string $name): array
    {
        $root = function_exists('runtime_path') ? runtime_path() : base_path() . '/runtime';
        $paths = [];
        $exact = $root . '/' . $name;
        if (file_exists($exact) || is_link($exact)) {
            $paths[] = $exact;
        }
        foreach ((array)glob($root . '/' . $name . '-*') as $path) {
            $paths[] = $path;
        }
        foreach ((array)glob($root . '/' . $name . '.*') as $path) {
            $paths[] = $path;
        }
        $paths = array_values(array_unique($paths));

        $removed = 0;
        $failed = [];
        foreach ($paths as $path) {
            try {
                if (is_link($path) || is_file($path)) {
                    if (!@unlink($path)) {
                        $failed[] = $path;
                        continue;
                    }
                } elseif (is_dir($path)) {
                    self::removeDirectory($path);
                } else {
                    continue;
                }
                $removed++;
            } catch (Throwable $e) {
                $failed[] = $path;
            }
        }
        return [$removed, $failed];
    }

    /**
     * 递归删除应用目录；符号链接只删链接本身，不跟随到目录外。
     */
    protected static function removeDirectory(string $path): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $name = $item->getPathname();
            if ($item->isLink() || $item->isFile()) {
                if (!@unlink($name)) {
                    throw new \RuntimeException('无法删除文件：' . $name);
                }
                continue;
            }
            if ($item->isDir() && !@rmdir($name)) {
                throw new \RuntimeException('无法删除目录：' . $name);
            }
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('无法删除应用目录：' . $path);
        }
    }

    /**
     * @return array<int, string>
     */
    protected static function tablesFromSql(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $sql = (string)@file_get_contents($file);
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) {
            return array_values(array_unique($m[1]));
        }
        return [];
    }

    protected static function runSqlFile(string $file): void
    {
        $content = (string)@file_get_contents($file);
        if ($content === '') {
            return;
        }
        $content = (string)preg_replace('/^\s*--.*$/m', '', $content);
        $content = (string)preg_replace('~/\*.*?\*/~s', '', $content);
        foreach (preg_split('/;\s*(?:\n|$)/', $content) ?: [] as $sql) {
            $sql = trim($sql);
            if ($sql === '') {
                continue;
            }
            Db::connection('mysql')->statement($sql);
        }
    }
}
