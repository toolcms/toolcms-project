<?php

namespace plugin\toolcms\app\service;

/**
 * TOOLCMS-specific plugin loader.
 *
 * Plugins belong only to TOOLCMS: directories live under plugin/toolcms/plugins/{name}/ and are
 * not scanned/registered by config/plugin like Webman plugins, nor do they affect other plugins on the site.
 *
 * Directory structure:
 *   plugin/toolcms/plugins/{name}/
 *     plugin.php              Plugin manifest (required)
 *     Plugin.php              Plugin class: boot()/install()/uninstall(), plus hook methods (optional)
 *     install.sql             Installation tables (optional)
 *     uninstall.sql           Uninstallation tables (optional)
 *     routes.php              Front-end routes (optional, effective after a webman reload)
 *     admin/view/{view}.blade.php   Custom admin page (optional)
 *     admin/view/settings.blade.php Plugin settings page (required when settings are declared)
 *
 * State file: plugin/toolcms/config/plugins.json
 *   {"state": {"seo_tools": {"enabled": true, "installed": true, ...}},
 *    "settings": {"seo_tools": {"default_keywords": "..."}}}
 *
 * This class only handles "discovery / state / settings / hook loading"; actual installation, menu mounting and uninstallation
 * live in app/admin/service/PluginService.php, and front-end requests never load admin services.
 */
class PluginLoader
{
    /**
     * Plugin directory-name rule: starts with a lowercase letter, 2-30 characters.
     */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,29}$/';

    /**
     * State cache.
     * @var array|null
     */
    protected static ?array $stateCache = null;

    /**
     * File fingerprint corresponding to the state cache (mtime:size:md5; second-level mtime is insufficient:
     * two writes within the same second leave mtime unchanged, so the worker keeps using the stale cache and a later
     * settings save wipes plugins installed in between - the symptom is "present in admin, inactive on the front end").
     * @var string
     */
    protected static string $stateCacheStamp = '';

    /**
     * Manifest cache.
     * @var array
     */
    protected static array $manifestCache = [];

    /**
     * State + directory mtime corresponding to the manifest cache.
     * @var string
     */
    protected static string $manifestCacheStamp = '';

    /**
     * Last time the manifest stamp was computed (second-level throttling).
     *
     * Computing the stamp stats every plugin.php, which costs 5ms+ per pass on Windows.
     * In a resident process each request may read settings a dozen times; without throttling the cost would be amplified by an order of magnitude,
     * so it is recomputed at most once per second: configuration changes take effect within at most 1 second.
     * @var float
     */
    protected static float $stampCheckedAt = 0.0;

    /**
     * Cache of merged settings: [plugin name => settings array]; the manifest stamp it belongs to is $settingsCacheStamp.
     * @var array<string, array>
     */
    protected static array $settingsCache = [];

    /**
     * Manifest stamp corresponding to the settings cache.
     * @var string
     */
    protected static string $settingsCacheStamp = '';

    /**
     * Plugin root directory.
     * @return string
     */
    public static function pluginsPath(): string
    {
        return base_path() . '/plugin/toolcms/plugins';
    }

    /**
     * A single plugin directory.
     * @param string $name
     * @return string
     */
    public static function pluginPath(string $name = ''): string
    {
        $root = self::pluginsPath();
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * State file path.
     * @return string
     */
    public static function stateFile(): string
    {
        return base_path() . '/plugin/toolcms/config/plugins.json';
    }

    /**
     * State-file fingerprint (mtime:size:md5), '0' when it does not exist.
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
     * Clear in-process caches (call after uploading/deleting a plugin directory).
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
     * Whether the plugin directory name is valid.
     * @param string $name
     * @return bool
     */
    public static function isValidName(string $name): bool
    {
        return $name !== '' && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * Full state (empty structure when no plugin has ever been installed).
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
     * Write the state file (write a temp file first, then replace, so concurrent reads never see half-written JSON).
     *
     * Always build on the latest on-disk content and overwrite same-named entries with the caller's items: the worker is a
     * long-running process and the caller's state may come from a cache a few seconds old; overwriting wholesale would wipe
     * plugins installed in the meantime (or settings just saved), showing "enabled in admin but completely inactive on the
     * front end". To actually remove an entry (uninstall), use forget(); do not rely on overwrite.
     *
     * @param array $state
     * @return bool
     */
    public static function saveState(array $state): bool
    {
        return self::writeState($state['state'] ?? [], $state['settings'] ?? []);
    }

    /**
     * Delete a plugin's state and settings (for uninstall only).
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
     * @param string $remove Plugin name to remove.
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

        // Overwrite would erase entries extra on disk; leave a record here to help trace who did it later.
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
     * List of all available plugins: [directory name => manifest].
     * @return array<string, array>
     */
    public static function manifests(): array
    {
        $dir = self::pluginsPath();
        // Only clear the stat cache for this directory; do not use argument-less clearstatcache(): the latter clears the entire
        // Invalidate all of the process's stat cache; subsequent template/static-file checks go back to disk.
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
     * Manifest cache stamp: state-file mtime + plugin-directory mtime + mtime of every plugin.php.
     *
     * If only the first two were used, editing plugin.php content would change neither the state file nor the directory mtime,
     * so the stamp would never change and the resident process would forever return the stale manifest, making manifest edits ineffective.
     * @param string $dir
     * @return string
     */
    protected static function manifestStamp(string $dir): string
    {
        // Repeated calls within one second reuse the last result, avoiding stat-ing all 20+ plugin.php files on every request.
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
                // mtime has only second-level precision and rewrites within the same second would be missed, so include the file size.
                $parts[$name] = is_file($file)
                    ? (int)filemtime($file) . '.' . (int)filesize($file)
                    : '0';
            }
        }
        return implode('|', $parts);
    }

    /**
     * A single plugin manifest.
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
     * Manifest of enabled plugins (only these are loaded for front-end hooks).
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
     * Whether it is enabled.
     * @param string $name
     * @return bool
     */
    public static function isEnabled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['enabled']);
    }

    /**
     * Whether it is installed (install script ran / tables created).
     * @param string $name
     * @return bool
     */
    public static function isInstalled(string $name): bool
    {
        return !empty(self::state()['state'][$name]['installed']);
    }

    /**
     * Plugin settings: manifest defaults plus admin-saved values.
     * @param string $name
     * @return array
     */
    public static function settings(string $name): array
    {
        $manifest = self::manifest($name);
        if ($manifest === null) {
            return [];
        }
        // Under the same manifest stamp the merged result does not change, so cache it.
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
     * Save settings for a single plugin.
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
     * Default manifest values.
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
     * Read plugin.php; exceptions and invalid manifests both return null.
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
