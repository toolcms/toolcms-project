<?php

namespace plugin\toolcms\app\service;

use support\Log;
use Throwable;

/**
 * TOOLCMS plugin hook bus.
 *
 * Serves only TOOLCMS's own plugin system (plugin/toolcms/plugins) and is not registered with Webman global events,
 * so listeners here apply only to the TOOLCMS front end/admin and cannot affect other plugins on the same site.
 *
 * The core fires at fixed points:
 *   Hook::listen('toolcms.admin.article.saved', $article, false);   // action, no return value
 *   $data = Hook::filter('toolcms.front.list.data', $data);          // filter, the return value replaces the original
 *
 * Plugin registration:
 *   Hook::add('toolcms.front.output', [Plugin::class, 'output'], 20);
 *   // or declare 'hooks' => ['toolcms.front.output' => [Plugin::class, 'output']] in plugin.php
 *
 * Loading timing: the mtime of config/plugins.json is checked every time a hook fires;
 * after a change all plugin hooks reload automatically, so enabling/disabling plugins does not require a webman restart.
 * Exceptions thrown by plugins are swallowed and logged; one plugin must not take down the whole front end with a 500.
 */
class Hook
{
    /**
     * Listeners: [hook name => [priority => [callable, ...]]]
     * @var array<string, array<int, array<int, callable>>>
     */
    protected static array $listeners = [];

    /**
     * Whether it has already been loaded according to the current plugin state.
     * @var bool
     */
    protected static bool $booted = false;

    /**
     * File fingerprint of config/plugins.json at the last load (mtime:size:md5).
     * @var string
     */
    protected static string $bootedAt = '';

    /**
     * Plugins that failed to load (avoid repeating the error on every request under the same state).
     * @var array<string, string>
     */
    protected static array $bootErrors = [];

    /**
     * Name of the plugin currently being booted (used to count how many hooks each plugin registers).
     * @var string|null
     */
    protected static ?string $currentPlugin = null;

    /**
     * Number of hook listeners actually registered by each plugin: [plugin name => count].
     * @var array<string, int>
     */
    protected static array $pluginHookCounts = [];

    /**
     * Register a listener.
     * @param string $name Hook name.
     * @param callable $callback
     * @param int $priority Smaller values run first.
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
     * Remove listeners: pass only the hook name to remove all, or pass a callback to remove exactly that one.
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
     * Fire an action (return value ignored).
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
     * Fire a filter: when the callback returns a non-null value it replaces the current value.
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
                // A 404 explicitly thrown by a plugin must propagate upward so Webman renders the 404 page;
                // Other exceptions are still logged and skipped per the original logic, so a plugin failure cannot take down the front end.
                if ($e instanceof \support\exception\PageNotFoundException) {
                    throw $e;
                }
                self::logError($name, $e);
            }
        }
        return $value;
    }

    /**
     * Whether the hook has any listener attached.
     * @param string $name
     * @return bool
     */
    public static function has(string $name): bool
    {
        self::ensureBooted();
        return !empty(self::$listeners[$name]);
    }

    /**
     * Currently registered hooks (for debugging).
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
     * Number of hook listeners actually registered by each plugin.
     * @return array<string, int>
     */
    public static function pluginHookCounts(): array
    {
        self::ensureBooted();
        return self::$pluginHookCounts;
    }

    /**
     * Records of plugin load failures (shown on the plugin management page).
     * @return array<string, string>
     */
    public static function bootErrors(): array
    {
        self::ensureBooted();
        return self::$bootErrors;
    }

    /**
     * Clear listeners and force plugins to reload on the next trigger.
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
     * Flatten the callback list by priority.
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
     * Load listeners according to the current plugin state (automatically re-run when the state file changes).
     * @return void
     */
    protected static function ensureBooted(): void
    {
        $mtime = PluginLoader::stateMtime();
        if (self::$booted && $mtime === self::$bootedAt) {
            return;
        }
        // Mark first to prevent re-entry when a plugin calls Hook::add again inside boot().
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
     * Register the hooks declared in plugin.php.
     * @param array $manifest
     * @return void
     */
    protected static function registerManifestHooks(array $manifest): void
    {
        foreach ((array)($manifest['hooks'] ?? []) as $hookName => $listeners) {
            if (!is_string($hookName) || $hookName === '') {
                continue;
            }
            // Accepts a single callable or a list of callables.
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
     * Log a plugin exception.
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
