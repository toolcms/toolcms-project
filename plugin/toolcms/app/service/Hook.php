<?php

namespace plugin\toolcms\app\service;

use support\Log;
use Throwable;

/**
 * TOOLCMS 插件钩子总线
 *
 * 只服务 TOOLCMS 自己的插件体系（plugin/toolcms/plugins），不注册到 Webman 全局事件，
 * 因此这里的监听只对 TOOLCMS 前台/后台有效，不会影响同站点里的其它插件。
 *
 * 核心在固定位置触发：
 *   Hook::listen('toolcms.admin.article.saved', $article, false);   // 动作，无返回值
 *   $data = Hook::filter('toolcms.front.list.data', $data);          // 过滤器，返回值替换原值
 *
 * 插件注册：
 *   Hook::add('toolcms.front.output', [Plugin::class, 'output'], 20);
 *   // 或在 plugin.php 里声明 'hooks' => ['toolcms.front.output' => [Plugin::class, 'output']]
 *
 * 加载时机：每次触发钩子时检查 config/plugins.json 的 mtime，
 * 变更后自动重载全部插件钩子，启用/停用插件不需要重启 webman。
 * 插件抛出的异常会被吞掉并写日志，不允许一个插件把整个前台打成 500。
 */
class Hook
{
    /**
     * 监听器：[钩子名 => [优先级 => [callable, ...]]]
     * @var array<string, array<int, array<int, callable>>>
     */
    protected static array $listeners = [];

    /**
     * 是否已按当前插件状态加载过
     * @var bool
     */
    protected static bool $booted = false;

    /**
     * 上次加载时 config/plugins.json 的文件指纹（mtime:size:md5）
     * @var string
     */
    protected static string $bootedAt = '';

    /**
     * 加载失败的插件（避免同一次状态下一次请求里反复报错）
     * @var array<string, string>
     */
    protected static array $bootErrors = [];

    /**
     * 当前正在 boot 的插件名（用于统计每个插件注册了多少个钩子）
     * @var string|null
     */
    protected static ?string $currentPlugin = null;

    /**
     * 每个插件实际注册的钩子监听数量：[插件名 => 数量]
     * @var array<string, int>
     */
    protected static array $pluginHookCounts = [];

    /**
     * 注册监听
     * @param string $name 钩子名
     * @param callable $callback
     * @param int $priority 数值越小越先执行
     * @return void
     */
    public static function add(string $name, callable $callback, int $priority = 10): void
    {
        self::ensureBooted();
        self::$listeners[$name][$priority][] = $callback;
        ksort(self::$listeners[$name]);
        if (self::$currentPlugin !== null) {
            self::$pluginHookCounts[self::$currentPlugin] = (self::$pluginHookCounts[self::$currentPlugin] ?? 0) + 1;
        }
    }

    /**
     * 移除监听：只传钩子名移除全部，传回调则精确移除
     * @param string $name
     * @param callable|null $callback
     * @return void
     */
    public static function remove(string $name, ?callable $callback = null): void
    {
        if ($callback === null) {
            unset(self::$listeners[$name]);
            return;
        }
        foreach (self::$listeners[$name] ?? [] as $priority => $callbacks) {
            foreach ($callbacks as $index => $item) {
                if ($item === $callback) {
                    unset(self::$listeners[$name][$priority][$index]);
                }
            }
            if (empty(self::$listeners[$name][$priority])) {
                unset(self::$listeners[$name][$priority]);
            }
        }
        if (empty(self::$listeners[$name])) {
            unset(self::$listeners[$name]);
        }
    }

    /**
     * 触发动作（不关心返回值）
     * @param string $name
     * @param mixed ...$args
     * @return void
     */
    public static function listen(string $name, ...$args): void
    {
        self::ensureBooted();
        foreach (self::callbacks($name) as $callback) {
            try {
                $callback(...$args);
            } catch (Throwable $e) {
                self::logError($name, $e);
            }
        }
    }

    /**
     * 触发过滤器：回调返回值不为 null 时替换当前值
     * @param string $name
     * @param mixed $value
     * @param mixed ...$args
     * @return mixed
     */
    public static function filter(string $name, $value, ...$args)
    {
        self::ensureBooted();
        foreach (self::callbacks($name) as $callback) {
            try {
                $result = $callback($value, ...$args);
                if ($result !== null) {
                    $value = $result;
                }
            } catch (Throwable $e) {
                // 插件显式抛出的 404 需要继续向上抛，交给 Webman 输出 404 页面；
                // 其余异常仍按原逻辑记录后跳过，避免插件故障拖垮前台。
                if ($e instanceof \support\exception\PageNotFoundException) {
                    throw $e;
                }
                self::logError($name, $e);
            }
        }
        return $value;
    }

    /**
     * 钩子上是否挂了监听
     * @param string $name
     * @return bool
     */
    public static function has(string $name): bool
    {
        self::ensureBooted();
        return !empty(self::$listeners[$name]);
    }

    /**
     * 当前已注册的钩子（调试用）
     * @return array<string, int>
     */
    public static function registered(): array
    {
        self::ensureBooted();
        $result = [];
        foreach (self::$listeners as $name => $priorities) {
            $count = 0;
            foreach ($priorities as $callbacks) {
                $count += count($callbacks);
            }
            $result[$name] = $count;
        }
        ksort($result);
        return $result;
    }

    /**
     * 每个插件实际注册的钩子监听数量
     * @return array<string, int>
     */
    public static function pluginHookCounts(): array
    {
        self::ensureBooted();
        return self::$pluginHookCounts;
    }

    /**
     * 插件加载失败的记录（插件管理页展示）
     * @return array<string, string>
     */
    public static function bootErrors(): array
    {
        self::ensureBooted();
        return self::$bootErrors;
    }

    /**
     * 清空监听并强制下次触发时重新加载插件
     * @return void
     */
    public static function reset(): void
    {
        self::$listeners = [];
        self::$booted = false;
        self::$bootedAt = '';
        self::$bootErrors = [];
        self::$currentPlugin = null;
        self::$pluginHookCounts = [];
    }

    /**
     * 按优先级拍平回调列表
     * @param string $name
     * @return callable[]
     */
    protected static function callbacks(string $name): array
    {
        if (empty(self::$listeners[$name])) {
            return [];
        }
        $callbacks = [];
        foreach (self::$listeners[$name] as $items) {
            foreach ($items as $callback) {
                $callbacks[] = $callback;
            }
        }
        return $callbacks;
    }

    /**
     * 按当前插件状态加载监听（状态文件变化时自动重来一遍）
     * @return void
     */
    protected static function ensureBooted(): void
    {
        $mtime = PluginLoader::stateMtime();
        if (self::$booted && $mtime === self::$bootedAt) {
            return;
        }
        // 先标记，防止插件 boot() 里再调 Hook::add 时重复进入
        self::$booted = true;
        self::$bootedAt = $mtime;
        self::$listeners = [];
        self::$bootErrors = [];
        self::$currentPlugin = null;
        self::$pluginHookCounts = [];

        foreach (PluginLoader::enabledManifests() as $name => $manifest) {
            self::$currentPlugin = $name;
            try {
                self::registerManifestHooks($manifest);
                $class = (string)($manifest['plugin'] ?? '');
                if ($class !== '' && class_exists($class) && method_exists($class, 'boot')) {
                    $class::boot();
                }
            } catch (Throwable $e) {
                self::$bootErrors[$name] = $e->getMessage();
                Log::error('toolcms plugin boot failed [' . $name . ']: ' . $e->getMessage()
                    . ' @ ' . $e->getFile() . ':' . $e->getLine());
            } finally {
                self::$currentPlugin = null;
            }
        }
    }

    /**
     * 注册 plugin.php 里声明的钩子
     * @param array $manifest
     * @return void
     */
    protected static function registerManifestHooks(array $manifest): void
    {
        foreach ((array)($manifest['hooks'] ?? []) as $hookName => $listeners) {
            if (!is_string($hookName) || $hookName === '') {
                continue;
            }
            // 支持单个 callable 或 callable 列表
            if (is_callable($listeners) && !is_array($listeners)) {
                $listeners = [$listeners];
            } elseif (is_array($listeners) && isset($listeners[0]) && is_string($listeners[0]) && count($listeners) === 2) {
                $listeners = [$listeners];
            }
            foreach ((array)$listeners as $item) {
                $callback = null;
                $priority = 10;
                if (is_array($item) && isset($item['callback'])) {
                    $callback = $item['callback'];
                    $priority = (int)($item['priority'] ?? 10);
                } elseif (is_callable($item)) {
                    $callback = $item;
                }
                if ($callback !== null && is_callable($callback)) {
                    self::$listeners[$hookName][$priority][] = $callback;
                    ksort(self::$listeners[$hookName]);
                    if (self::$currentPlugin !== null) {
                        self::$pluginHookCounts[self::$currentPlugin] = (self::$pluginHookCounts[self::$currentPlugin] ?? 0) + 1;
                    }
                }
            }
        }
    }

    /**
     * 记录插件异常
     * @param string $name
     * @param Throwable $e
     * @return void
     */
    protected static function logError(string $name, Throwable $e): void
    {
        Log::error('toolcms hook [' . $name . '] failed: ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
}
