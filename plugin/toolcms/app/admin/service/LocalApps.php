<?php

namespace plugin\toolcms\app\admin\service;

use support\Db;
use Throwable;
use plugin\toolcms\app\service\PluginLoader;

/**
 * TOOLCMS local-app registry.
 *
 * An app is an independent Webman app sibling to toolcms under plugin/{name}; it is not a TOOLCMS plugin
 * and does not depend on the official webman-admin. TOOLCMS handles only three things:
 *   1. Scan local-app directories and read the toolcms.php manifest;
 *   2. Run the app's own install script against the TOOLCMS main database;
 *   3. Mount the app's config/menu.php into the TOOLCMS left navigation.
 *
 * State is stored in plugin/toolcms/config/apps.json, separate from the TOOLCMS plugin state file.
 */
class LocalApps
{
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,29}$/';

    protected const PROTECTED = ['toolcms', 'plugin_market'];

    protected static ?array $stateCache = null;

    protected static ?string $stateCacheStamp = null;

    /** Process-level cache of app manifests (config/app.php + toolcms.php + menu.php); a webman restart is required after manifest changes. */
    protected static ?array $manifestCache = null;

    /** Timestamp (seconds, float) of the last apps.json fingerprint check. */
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
        // Front-end pages (especially list pages with hundreds or thousands of internal links) repeatedly ask "is this the primary app",
        // Running clearstatcache+filemtime+filesize+md5_file every time is too expensive. Add a fingerprint check to this
        // Very short throttle window: reuse the previous result within 0.3s; enable/disable and primary-app changes take effect with at most 0.3s delay.
        if (self::$stateCache !== null && (microtime(true) - self::$stateCheckedAt) < 0.3) {
            return self::$stateCache;
        }

        $file = self::stateFile();
        clearstatcache(true, $file);
        self::$stateCheckedAt = microtime(true);
        $stamp = '0';
        if (is_file($file)) {
            // Second-level mtime is not enough: within the same second, when toggling true->false both mtime and file size may stay unchanged.
            // apps.json is very small; include a content digest so enable/disable state takes effect immediately across multiple workers.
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
     * After an app is enabled/disabled, invalidate the whole page cache so a disabled app does not keep serving a stale 200 page.
     * Silently skips when the optimized plugin is not installed/enabled, avoiding a hard dependency of the local app market on the cache plugin.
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
            // Cache-cleanup failure must not affect app enable/disable itself.
        }
    }

    /**
     * Local-app manifest. Scans only the plugin root directory and does not recurse into TOOLCMS's own plugins.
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
                    // Without toolcms.php, an app is treated as a local app only when it has both app/ and config/app.php.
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
                            // Fixed secondary-directory prefix: when not serving as the primary app, the front end is mounted under this directory, e.g. /age, /weather.
                            // By default derive from the directory name by stripping the tool_ prefix, e.g. tool_age -> /age.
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
     * Install: run the app's install SQL or api/Install.php; data is stored uniformly in the TOOLCMS main database.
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
     * Uninstall: disable, remove the menu registration, and delete the app's data tables; keep the code directory.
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
     * Delete an app: drop its tables, remove its registration, and permanently delete the entire app directory.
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
     * App groups in the TOOLCMS left navigation.
     *
     * @return array<int, array>
     */
    public static function menuGroups(): array
    {
        // After the "Local Apps" plugin is disabled, the app's own data and front-end routes are kept;
        // But local apps are no longer centrally managed by TOOLCMS, and their menus are no longer mounted on the left.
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
     * Primary app: the local app currently occupying the root directory `/`.
     *
     * Only apps declaring front_root = true in the manifest are eligible; after the app is disabled, uninstalled or deleted,
     * the primary app becomes invalid automatically and the root directory is returned to TOOLCMS's own home page, with no extra state cleanup.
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
     * Fixed secondary-directory prefix of an app, e.g. /age, /weather.
     *
     * The manifest can declare it explicitly with front_prefix in toolcms.php; when absent it is derived from the directory name by stripping the tool_ prefix.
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
     * Front-end mount prefix: returns '' when set as the primary app (occupies root /), otherwise returns the fixed secondary-directory prefix.
     *
     * Each app's route registration, in-site links and static assets all go through this resolver, keeping "primary app at root, the rest in secondary directories" consistent.
     */
    public static function appBase(string $name): string
    {
        return self::isRootApp($name) ? '' : self::appPrefix($name);
    }

    /**
     * Set the primary app. Only one app can occupy the root directory at a time; setting it again replaces the previous one automatically.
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
     * Unset the primary app: the root directory is returned to the TOOLCMS home page, and the former app moves back to a secondary directory.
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
     * Drop the data tables declared by an app manifest.
     *
     * First run the optional uninstall.sql, then as a fallback drop tables declared in install.sql that still exist.
     * Core TOOLCMS tables are always skipped to prevent an app script from mistakenly deleting the main site's data.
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
     * Runtime files left after deleting an app directory, such as caches and upload temp directories.
     * Conventionally placed under runtime/{name}, runtime/{name}-*, runtime/{name}.*.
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
     * Recursively delete an app directory; symlinks delete only the link itself without following outside the directory.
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
