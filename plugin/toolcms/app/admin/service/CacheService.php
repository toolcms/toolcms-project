<?php

namespace plugin\toolcms\app\admin\service;

use Throwable;

/**
 * System cleanup list and cache cleaning.
 *
 * Four categories:
 * - safe: regenerable runtime caches, temp files, thumbnail caches, assets of disabled editors, orphaned assets whose theme source was deleted;
 * - theme: static assets of themes still installed but disabled; after deletion the theme package must be re-imported before re-enabling;
 * - data: logs and backups; deletion does not affect front-end/back-end operation but content cannot be recovered;
 * - protected: the currently enabled theme and editor assets, which must not be deleted.
 */
class CacheService
{
    public const GROUP_SAFE = 'safe';
    public const GROUP_THEME = 'theme';
    public const GROUP_DATA = 'data';
    public const GROUP_PROTECTED = 'protected';

    protected static ?string $token = null;

    /**
     * Cleanable runtime cache directories.
     * @return array<string, array{name:string,note:string,min_age?:int}>
     */
    protected static function runtimeTargets(): array
    {
        return [
            'cache' => [
                'name' => '框架缓存',
                'note' => '类索引缓存，删除后自动重建。',
            ],
            'views' => [
                'name' => '编译视图',
                'note' => 'Blade / ThinkPHP 编译模板，下次渲染自动重新编译。',
            ],
            'optimized' => [
                'name' => '整页缓存',
                'note' => '前台整页 HTML 缓存，删除后自动重建。',
            ],
            'tool_guoxue-cache' => [
                'name' => '国学缓存',
                'note' => '国学插件的模板与数据缓存，页面访问时自动重建。',
            ],
            'toolcms/template' => [
                'name' => 'TOOLCMS 模板缓存',
                'note' => 'Smarty 模板编译缓存，删除后自动重新编译。',
            ],
            'plugin-market' => [
                'name' => '插件市场缓存',
                'note' => '插件市场列表缓存，下次打开插件市场自动拉取。',
            ],
            'tmp' => [
                'name' => '临时文件',
                'note' => '验证码等运行临时文件，删除后按需重新生成。',
            ],
            'tool_guoxue-upload' => [
                'name' => '国学上传过期分片',
                'note' => '国学插件上传的分片临时文件，只清理 24 小时前的分片，正在进行的上传不受影响。',
                'min_age' => 86400,
            ],
        ];
    }

    /**
     * Runtime data: deletion does not affect front-end/back-end operation, but content cannot be recovered.
     * @return array<string, array{name:string,note:string}>
     */
    protected static function runtimeDataTargets(): array
    {
        return [
            'logs' => [
                'name' => '运行日志',
                'note' => '历史运行日志，删除后无法再排查旧问题；不影响前后台运行。',
            ],
            'backup' => [
                'name' => '数据库与站点备份',
                'note' => '数据库、站点备份文件，删除后不可恢复；不影响前后台运行。',
            ],
        ];
    }

    /**
     * All cache and asset entries.
     * @return array<int, array>
     */
    public static function catalog(): array
    {
        $entries = [];

        foreach (self::runtimeTargets() as $relative => $meta) {
            if (str_starts_with($relative, 'tool_guoxue-') && !self::localAppEnabled('tool_guoxue')) {
                continue;
            }
            $path = runtime_path($relative);
            if (!is_dir($path) || is_link($path)) {
                continue;
            }
            $entry = self::entry(
                'runtime:' . $relative,
                self::GROUP_SAFE,
                $meta['name'],
                $path,
                $meta['note'],
                true,
                (int)($meta['min_age'] ?? 0)
            );
            $entries[] = $entry;
        }

        foreach (self::runtimeDataTargets() as $relative => $meta) {
            $path = runtime_path($relative);
            if (!is_dir($path) || is_link($path)) {
                continue;
            }
            $entry = self::entry(
                'runtime:' . $relative,
                self::GROUP_DATA,
                $meta['name'],
                $path,
                $meta['note'],
                true
            );
            $entries[] = $entry;
        }

        $thumbPath = base_path() . '/plugin/toolcms/public/upload/thumb';
        if (is_dir($thumbPath) && !is_link($thumbPath)) {
            $thumbEntry = self::entry(
                'thumb:upload',
                self::GROUP_SAFE,
                '缩略图缓存',
                $thumbPath,
                'thumb 插件按需生成的缩略图，删除后再次访问自动重建。',
                true
            );
            if ($thumbEntry['files'] > 0) {
                $entries[] = $thumbEntry;
            }
        }

        $activeEditor = EditorManager::activeName();
        $editorRoot = base_path() . '/plugin/toolcms/public/editor/asset';
        if (is_dir($editorRoot)) {
            foreach (scandir($editorRoot) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $path = $editorRoot . '/' . $name;
                if (!is_dir($path) || is_link($path)) {
                    continue;
                }
                if (str_starts_with($name, '.')) {
                    $entries[] = self::entry(
                        'editor-staging:' . $name,
                        self::GROUP_SAFE,
                        '编辑器发布残留',
                        $path,
                        '上次发布中断留下的临时目录，可以删除。',
                        true
                    );
                    continue;
                }
                $active = $name === $activeEditor;
                $entries[] = self::entry(
                    'editor:' . $name,
                    $active ? self::GROUP_PROTECTED : self::GROUP_SAFE,
                    '编辑器资源 · ' . $name,
                    $path,
                    $active ? '当前编辑器正在使用，不能删除。' : '未启用的编辑器插件资源，再次启用时自动重新发布。',
                    !$active
                );
            }
        }

        $activeTheme = ThemeService::active();
        $installedThemes = ThemeService::themes();
        $themeRoot = base_path() . '/plugin/toolcms/public/themes';
        if (is_dir($themeRoot)) {
            foreach (scandir($themeRoot) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $path = $themeRoot . '/' . $name;
                if (!is_dir($path) || is_link($path)) {
                    continue;
                }
                if ($name === $activeTheme) {
                    $entries[] = self::entry(
                        'theme:' . $name,
                        self::GROUP_PROTECTED,
                        '主题静态资源 · ' . $name,
                        $path,
                        '当前启用主题正在使用，不能删除。',
                        false
                    );
                    continue;
                }
                if (isset($installedThemes[$name])) {
                    $entries[] = self::entry(
                        'theme:' . $name,
                        self::GROUP_THEME,
                        '未启用主题 · ' . $name,
                        $path,
                        '已安装但未启用。删除后需重新导入主题包，否则再次启用会缺图片和 CSS。',
                        true
                    );
                    continue;
                }
                $entries[] = self::entry(
                    'theme-orphan:' . $name,
                    self::GROUP_SAFE,
                    '孤立主题资源 · ' . $name,
                    $path,
                    '主题源目录已不存在，只剩 public 静态文件，可以删除。',
                    true
                );
            }
        }

        return $entries;
    }

    /**
     * Aggregate by group.
     * @param array<int, array> $entries
     * @return array{files:int,bytes:int,human:string,count:int}
     */
    public static function totals(array $entries): array
    {
        $files = 0;
        $bytes = 0;
        foreach ($entries as $entry) {
            $files += (int)$entry['files'];
            $bytes += (int)$entry['bytes'];
        }
        return [
            'files' => $files,
            'bytes' => $bytes,
            'human' => self::humanBytes($bytes),
            'count' => count($entries),
        ];
    }

    /**
     * Whether a local app is enabled. Apps such as tool_guoxue are not required by TOOLCMS,
     * and when not installed or app.enable=false their cache entries should not appear.
     */
    protected static function localAppEnabled(string $name): bool
    {
        $configFile = base_path('plugin/' . $name . '/config/app.php');
        if (!is_file($configFile)) {
            return false;
        }
        $config = include $configFile;
        return is_array($config) && !empty($config['enable']);
    }

    /**
     * Clean the entries selected in the UI.
     * @param array $ids
     * @return array
     */
    public static function clearSelected(array $ids): array
    {
        $entries = [];
        foreach (self::catalog() as $entry) {
            $entries[$entry['id']] = $entry;
        }

        $selected = [];
        $protected = 0;
        foreach ($ids as $id) {
            if (!is_string($id) || !isset($entries[$id])) {
                continue;
            }
            if (!$entries[$id]['deletable']) {
                $protected++;
                continue;
            }
            $selected[] = $entries[$id];
        }

        return self::clearEntries($selected, $protected);
    }

    /**
     * The login-free external URL only cleans safe caches and does not touch disabled themes or in-use assets.
     * @return array
     */
    public static function clearSafe(): array
    {
        $selected = [];
        foreach (self::catalog() as $entry) {
            if ($entry['group'] === self::GROUP_SAFE && $entry['deletable']) {
                $selected[] = $entry;
            }
        }
        return self::clearEntries($selected, 0);
    }

    /**
     * External login-free cleanup URL. The token is stored in runtime/toolcms/cache-token and is not placed in source configuration.
     */
    public static function remoteUrl(): string
    {
        $token = self::token();
        if ($token === '') {
            return '';
        }
        return self::baseUrl() . '/app/toolcms/cache/clear?token=' . rawurlencode($token);
    }

    /**
     * Regenerate the external token; the old URL becomes invalid immediately.
     */
    public static function rotateToken(): string
    {
        self::$token = null;
        return self::writeToken();
    }

    /**
     * Verify the external cleanup token.
     */
    public static function verifyToken(string $token): bool
    {
        $token = trim($token);
        $expected = self::token();
        if ($expected === '' || $token === '' || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
            return false;
        }
        return hash_equals($expected, $token);
    }

    /**
     * Current external token.
     */
    public static function token(): string
    {
        if (self::$token !== null && self::$token !== '') {
            return self::$token;
        }
        $file = self::tokenFile();
        if (is_file($file)) {
            $token = trim((string)@file_get_contents($file));
            if (preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
                self::$token = $token;
                return $token;
            }
        }
        return self::writeToken();
    }

    protected static function entry(
        string $id,
        string $group,
        string $name,
        string $path,
        string $note,
        bool $deletable,
        int $minAge = 0
    ): array {
        $files = 0;
        $bytes = 0;
        if (is_dir($path) && !is_link($path)) {
            self::measurePath($path, $files, $bytes);
        }
        $projectRoot = str_replace('\\', '/', base_path());
        $label = str_starts_with(str_replace('\\', '/', $path), $projectRoot . '/')
            ? substr(str_replace('\\', '/', $path), strlen($projectRoot) + 1)
            : str_replace('\\', '/', $path);
        return [
            'id' => $id,
            'group' => $group,
            'name' => $name,
            'path' => $path,
            'path_label' => $label,
            'note' => $note,
            'files' => $files,
            'bytes' => $bytes,
            'human' => self::humanBytes($bytes),
            'deletable' => $deletable,
            'min_age' => $minAge,
        ];
    }

    /**
     * @param array<int, array> $entries
     * @param int $protected
     * @return array
     */
    protected static function clearEntries(array $entries, int $protected): array
    {
        $start = microtime(true);
        $lock = self::acquireLock();
        if ($lock === null) {
            return [
                'ok' => false,
                'busy' => true,
                'files' => 0,
                'bytes' => 0,
                'human' => '0 B',
                'failed' => 0,
                'protected' => $protected,
                'duration_ms' => 0,
            ];
        }

        $files = 0;
        $bytes = 0;
        $failed = 0;
        try {
            foreach ($entries as $entry) {
                if (!is_dir($entry['path']) || is_link($entry['path'])) {
                    continue;
                }
                if (!empty($entry['min_age'])) {
                    self::clearPathOlderThan($entry['path'], time() - (int)$entry['min_age'], $files, $bytes, $failed);
                } else {
                    self::clearPath($entry['path'], $files, $bytes, $failed);
                }
                // Theme/editor assets are placed in separate directories per theme or plugin; after clearing, remove the empty directories too;
                // Keep the runtime root directory to avoid the framework re-checking the path on the next write.
                if (!str_starts_with($entry['id'], 'runtime:') && is_dir($entry['path'])) {
                    self::rmdirWithRetry($entry['path']);
                }
            }

            // Also invalidate the in-memory cache of the guoxue plugin in the current worker; other workers invalidate automatically via the stamp file.
            if (self::localAppEnabled('tool_guoxue')) {
                if (function_exists('gx_setting_cache_clear')) {
                    @gx_setting_cache_clear();
                }
                if (function_exists('gx_schema_cache_clear')) {
                    @gx_schema_cache_clear();
                }
            }
        } catch (Throwable $e) {
            $failed++;
            \support\Log::error('toolcms cache clear failed: ' . $e->getMessage());
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }

        return [
            'ok' => true,
            'busy' => false,
            'files' => $files,
            'bytes' => $bytes,
            'human' => self::humanBytes($bytes),
            'failed' => $failed,
            'protected' => $protected,
            'duration_ms' => (int)round((microtime(true) - $start) * 1000),
        ];
    }

    protected static function writeToken(): string
    {
        $dir = dirname(self::tokenFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $token = bin2hex(random_bytes(24));
        if (@file_put_contents(self::tokenFile(), $token, LOCK_EX) === false) {
            self::$token = null;
            return '';
        }
        self::$token = $token;
        return $token;
    }

    protected static function tokenFile(): string
    {
        return runtime_path('toolcms') . '/cache-token';
    }

    /**
     * Site root URL: prefer the global field domain; when empty, use the current request host.
     */
    protected static function baseUrl(): string
    {
        $scheme = strtolower(trim(explode(',', (string)request()->header('x-forwarded-proto', 'http'))[0]));
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'http';
        }

        $domain = '';
        try {
            $global = FieldService::values('global', 0);
            $domain = trim((string)($global['domain'] ?? ''));
        } catch (Throwable $e) {
            $domain = '';
        }

        if ($domain === '') {
            $base = $scheme . '://' . request()->host();
        } elseif (str_starts_with($domain, '//')) {
            $base = $scheme . ':' . $domain;
        } elseif (!preg_match('#^https?://#i', $domain)) {
            $base = $scheme . '://' . $domain;
        } else {
            $base = $domain;
        }
        return rtrim($base, '/');
    }

    /**
     * Concurrent cleanup allows only one execution, preventing the admin UI and an external URL from deleting the same batch of directories simultaneously.
     * @return resource|null
     */
    protected static function acquireLock()
    {
        $dir = runtime_path('toolcms');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return null;
        }
        $lock = @fopen($dir . '/cache-clear.lock', 'c');
        if ($lock === false) {
            return null;
        }
        if (!@flock($lock, LOCK_EX | LOCK_NB)) {
            @fclose($lock);
            return null;
        }
        return $lock;
    }

    protected static function measurePath(string $path, int &$files, int &$bytes, int $depth = 0): void
    {
        if ($depth > 20) {
            return;
        }
        $items = @scandir($path);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path . DIRECTORY_SEPARATOR . $item;
            if (is_link($full)) {
                $files++;
                continue;
            }
            if (is_dir($full)) {
                self::measurePath($full, $files, $bytes, $depth + 1);
                continue;
            }
            $files++;
            $size = @filesize($full);
            if ($size !== false) {
                $bytes += (int)$size;
            }
        }
    }

    /**
     * Delete only files/directories whose mtime is earlier than cutoff, avoiding removal of upload chunks currently being written.
     */
    protected static function clearPathOlderThan(
        string $path,
        int $cutoff,
        int &$files,
        int &$bytes,
        int &$failed,
        int $depth = 0
    ): void {
        if ($depth > 20) {
            $failed++;
            return;
        }
        $items = @scandir($path);
        if ($items === false) {
            $failed++;
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path . DIRECTORY_SEPARATOR . $item;
            $mtime = @filemtime($full);
            if ($mtime === false) {
                continue;
            }
            if (is_link($full)) {
                if ($mtime >= $cutoff) {
                    continue;
                }
                if (self::unlinkWithRetry($full)) {
                    $files++;
                } else {
                    $failed++;
                }
                continue;
            }
            if (is_dir($full)) {
                self::clearPathOlderThan($full, $cutoff, $files, $bytes, $failed, $depth + 1);
                $left = @scandir($full);
                if ($left !== false && $mtime < $cutoff && array_diff($left, ['.', '..']) === []) {
                    @rmdir($full);
                }
                continue;
            }
            if ($mtime >= $cutoff) {
                continue;
            }
            $size = @filesize($full);
            if (self::unlinkWithRetry($full)) {
                $files++;
                if ($size !== false) {
                    $bytes += (int)$size;
                }
            } else {
                $failed++;
            }
        }
    }

    protected static function clearPath(string $path, int &$files, int &$bytes, int &$failed, int $depth = 0): void
    {
        if ($depth > 20) {
            $failed++;
            return;
        }
        $items = @scandir($path);
        if ($items === false) {
            $failed++;
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path . DIRECTORY_SEPARATOR . $item;
            if (is_link($full)) {
                if (self::unlinkWithRetry($full)) {
                    $files++;
                } else {
                    $failed++;
                }
                continue;
            }
            if (is_dir($full)) {
                self::clearPath($full, $files, $bytes, $failed, $depth + 1);
                if (!self::rmdirWithRetry($full)) {
                    $failed++;
                }
                continue;
            }
            $size = @filesize($full);
            if (self::unlinkWithRetry($full)) {
                $files++;
                if ($size !== false) {
                    $bytes += (int)$size;
                }
            } else {
                $failed++;
            }
        }
    }

    protected static function unlinkWithRetry(string $file): bool
    {
        for ($i = 0; $i < 4; $i++) {
            if (@unlink($file)) {
                return true;
            }
            @clearstatcache(true, $file);
            usleep(50000);
        }
        return false;
    }

    protected static function rmdirWithRetry(string $dir): bool
    {
        for ($i = 0; $i < 4; $i++) {
            if (@rmdir($dir)) {
                return true;
            }
            @clearstatcache(true, $dir);
            usleep(50000);
        }
        return false;
    }

    public static function humanBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = min((int)floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $index);
        $text = $index === 0 ? (string)(int)$value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        return $text . ' ' . $units[$index];
    }
}
