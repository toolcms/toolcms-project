<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\Field;
use plugin\toolcms\app\service\PluginLoader;

/**
 * Unified entry point for the TOOLCMS content editor.
 *
 * Editors are provided by TOOLCMS plugins: a plugin manifest has type=editor and declares editor.assets,
 * and the plugin class implements static render(string $name, string $value, array $options): string.
 *
 * - Only enabled editor plugins appear in the "rich-text editor" selectable list of the field type.
 * - Markdown is also provided by the markdown plugin and is no longer built into EditorManager.
 * - Among enabled editor plugins, the first by directory order is used as the default content editor; when none is enabled, fall back to a plain textarea.
 * - Editor static assets are published automatically to plugin/toolcms/public/editor/asset/{plugin}/ on enable/first render,
 *   and removed automatically on disable/uninstall; the virtual route of EditorAssetController is used only when publishing fails.
 */
class EditorManager
{
    /**
     * Request objects whose assets have already been output, avoiding duplicate includes on the same page.
     * @var \WeakMap|null
     */
    protected static ?\WeakMap $assetsRequests = null;

    /**
     * Editors confirmed as published within this process.
     * @var array<string, bool>
     */
    protected static array $assetsPublished = [];

    /**
     * Enabled editor plugins.
     * @return array<string, array>
     */
    public static function editors(): array
    {
        $result = [];
        foreach (PluginLoader::enabledManifests() as $name => $manifest) {
            if ((string)($manifest['type'] ?? '') !== 'editor') {
                continue;
            }
            $editor = (array)($manifest['editor'] ?? []);
            $assets = (array)($editor['assets'] ?? []);
            $result[$name] = [
                'name' => $name,
                'title' => (string)($editor['title'] ?? $manifest['title'] ?? $name),
                'description' => (string)($manifest['description'] ?? ''),
                'class' => (string)($manifest['plugin'] ?? ''),
                'assets' => $assets,
                'is_markdown' => !empty($editor['markdown']) || $name === 'markdown',
            ];
        }
        return $result;
    }

    /**
     * Whether an enabled editor plugin exists.
     * @return bool
     */
    public static function hasEditors(): bool
    {
        return self::editors() !== [];
    }

    /**
     * Editor dropdown options for the field edit page.
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::editors() as $name => $editor) {
            $options[$name] = (string)$editor['title'];
        }
        return $options;
    }

    /**
     * Current default content-editor plugin name; empty string when no editor plugin is enabled.
     * @return string
     */
    public static function activeName(): string
    {
        $editors = self::editors();
        if (!$editors) {
            return '';
        }
        $configured = (string)config('plugin.toolcms.editor.active', '');
        if ($configured !== '' && isset($editors[$configured])) {
            return $configured;
        }
        return (string)array_key_first($editors);
    }

    /**
     * Current content editor information.
     * @return array
     */
    public static function activeInfo(): array
    {
        $editors = self::editors();
        if (!$editors) {
            return [
                'name' => '',
                'title' => '纯文本',
                'is_markdown' => false,
                'has_editor' => false,
            ];
        }
        $name = self::activeName();
        if (!isset($editors[$name])) {
            $name = (string)array_key_first($editors);
        }
        return [
            'name' => $name,
            'title' => (string)($editors[$name]['title'] ?? $name),
            'is_markdown' => !empty($editors[$name]['is_markdown']),
            'has_editor' => true,
        ];
    }

    /**
     * Write the default content editor, used to switch when a plugin is enabled.
     * @param string $name Editor plugin directory name.
     * @return bool
     */
    public static function setActive(string $name): bool
    {
        $file = base_path() . '/plugin/toolcms/config/editor.php';
        $content = "<?php\n\nreturn " . var_export(['active' => $name], true) . ";\n";
        return @file_put_contents($file, $content) !== false;
    }

    /**
     * Whether the Markdown editor plugin is currently in use.
     * @return bool
     */
    public static function isMarkdown(): bool
    {
        $info = self::activeInfo();
        return !empty($info['is_markdown']);
    }

    /**
     * Public directory for editor static assets.
     *
     * The URL /app/toolcms/... maps to plugin/toolcms/public in Webman,
     * so assets must be published into the plugin's own public, not the site-root public/app/toolcms.
     *
     * @param string $name
     * @return string
     */
    public static function assetsPath(string $name): string
    {
        return public_path('', 'toolcms') . '/editor/asset/' . $name;
    }

    /**
     * Publish static files from an editor plugin into public so Webman can serve them directly as static files.
     *
     * Production notes:
     * - The target directory is plugin/toolcms/public, not the site-root public.
     * - Write to a temp directory first, then atomically replace on success, preventing concurrent requests from reading a half-published set.
     * - Serialize publishing/cleanup with a file lock to avoid multiple workers deleting or copying simultaneously.
     * - The signature includes mtime + size of every asset file, so a plugin that changes only JS can refresh without bumping the version.
     *
     * @param string $name
     * @param bool $force
     * @return bool
     */
    public static function publishAssets(string $name, bool $force = false): bool
    {
        if (!PluginLoader::isValidName($name)) {
            return false;
        }
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return false;
        }

        $source = PluginLoader::pluginPath($name);
        $target = self::assetsPath($name);
        if (!is_dir($source)) {
            return false;
        }

        $assetsDir = dirname($target);
        if (!is_dir($assetsDir) && !@mkdir($assetsDir, 0755, true) && !is_dir($assetsDir)) {
            \support\Log::warning('toolcms editor asset publish failed [' . $name . ']: directory not writable: ' . $assetsDir);
            return false;
        }

        $stampFile = $target . '/.toolcms-assets.json';
        if (!$force && (self::$assetsPublished[$name] ?? false)) {
            $primary = self::primaryAssetFile($manifest);
            if (($primary === '' || is_file($target . '/' . $primary)) && is_file($stampFile)) {
                return true;
            }
            self::$assetsPublished[$name] = false;
        }

        $lockFile = self::lockFile($name);
        $lock = @fopen($lockFile, 'c');
        if ($lock === false) {
            \support\Log::warning('toolcms editor asset publish failed [' . $name . ']: lock file not writable: ' . $lockFile);
            return false;
        }
        if (!@flock($lock, LOCK_EX)) {
            @fclose($lock);
            \support\Log::warning('toolcms editor asset publish failed [' . $name . ']: lock busy');
            return false;
        }

        try {
            // After acquiring the lock, first clean temporary directories left by a previous interrupted process, preventing accumulation on Windows.
            foreach ((array)glob($assetsDir . '/.' . $name . '.publish-*') as $stale) {
                if (is_dir($stale)) {
                    self::deleteDir($stale);
                }
            }

            // Re-check after acquiring the lock, in case another worker has already finished publishing.
            $signature = self::assetsSignature($source, $manifest);
            if (!$force && is_file($stampFile)) {
                $stamp = json_decode((string)@file_get_contents($stampFile), true);
                if (is_array($stamp) && (string)($stamp['signature'] ?? '') === $signature) {
                    self::$assetsPublished[$name] = true;
                    return true;
                }
            }

            $staging = $assetsDir . '/.' . $name . '.publish-' . getmypid() . '-' . str_replace('.', '', uniqid('', true));
            if (!@mkdir($staging, 0755, true) && !is_dir($staging)) {
                return false;
            }

            $copied = 0;
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->isLink()) {
                        continue;
                    }
                    $path = str_replace('\\', '/', $file->getPathname());
                    $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $source))), '/');
                    if (!self::isAssetFile($relative)) {
                        continue;
                    }
                    $dest = $staging . '/' . $relative;
                    $dir = dirname($dest);
                    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                        continue;
                    }
                    if (@copy($file->getPathname(), $dest)) {
                        $copied++;
                    }
                }
            } catch (\Throwable $e) {
                self::deleteDir($staging);
                \support\Log::error('toolcms editor asset copy failed [' . $name . ']: ' . $e->getMessage());
                return false;
            }

            // On Windows, when the directory iterator still holds a handle, renaming a subdirectory fails; release it before replacing.
            unset($file, $iterator);
            gc_collect_cycles();

            if ($copied === 0) {
                self::deleteDir($staging);
                return false;
            }

            @file_put_contents($staging . '/.toolcms-assets.json', json_encode([
                'signature' => $signature,
                'version' => (string)($manifest['version'] ?? ''),
                'count' => $copied,
                'published_at' => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            // Back up the old directory first, then replace; if replacement fails, restore the old directory so the page never reads a half-published set of assets.
            $backup = '';
            if (is_dir($target) || is_link($target)) {
                $backup = $assetsDir . '/.' . $name . '.old-' . getmypid() . '-' . str_replace('.', '', uniqid('', true));
                if (!@rename($target, $backup)) {
                    self::deleteDir($target);
                    $backup = '';
                }
            }

            $renamed = false;
            for ($i = 0; $i < 5; $i++) {
                if (@rename($staging, $target)) {
                    $renamed = true;
                    break;
                }
                usleep(200000);
            }
            if (!$renamed) {
                if ($backup !== '' && is_dir($backup)) {
                    @rename($backup, $target);
                }
                self::deleteDir($staging);
                \support\Log::error('toolcms editor asset swap failed [' . $name . ']: ' . $target);
                return false;
            }

            if ($backup !== '') {
                self::deleteDir($backup);
            }
            clearstatcache(true, $target);
            self::$assetsPublished[$name] = true;
            return true;
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    /**
     * Delete published editor static assets (called on disable/uninstall/delete plugin).
     * @param string $name
     * @return bool
     */
    public static function removeAssets(string $name): bool
    {
        self::$assetsPublished[$name] = false;
        if (!PluginLoader::isValidName($name)) {
            return false;
        }
        $target = self::assetsPath($name);
        if (!is_dir($target) && !is_link($target)) {
            return true;
        }

        $assetsDir = dirname($target);
        if (!is_dir($assetsDir)) {
            return true;
        }
        $lockFile = self::lockFile($name);
        $lock = @fopen($lockFile, 'c');
        if ($lock === false) {
            return false;
        }
        if (!@flock($lock, LOCK_EX)) {
            @fclose($lock);
            return false;
        }
        try {
            return self::deleteDir($target);
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    /**
     * File lock shared by publishing/cleanup.
     * It lives under runtime, so it is not placed in public and cannot be accessed as a static asset.
     *
     * @param string $name
     * @return string
     */
    protected static function lockFile(string $name): string
    {
        $dir = runtime_path('toolcms/editor-assets');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/' . $name . '.lock';
    }

    /**
     * Asset signature: version + mtime/size of every publicly exposed file.
     * @param string $source
     * @param array $manifest
     * @return string
     */
    protected static function assetsSignature(string $source, array $manifest): string
    {
        $files = [];
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->isLink()) {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $relative = ltrim(substr($path, strlen(str_replace('\\', '/', $source))), '/');
                if (!self::isAssetFile($relative)) {
                    continue;
                }
                $files[$relative] = (int)$file->getSize() . ':' . (int)$file->getMTime();
            }
        } catch (\Throwable $e) {
            return md5((string)($manifest['version'] ?? ''));
        }
        ksort($files);
        return md5(json_encode([
            'version' => (string)($manifest['version'] ?? ''),
            'files' => $files,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The first js/css declared in the manifest, used to quickly check whether assets still exist.
     * @param array $manifest
     * @return string
     */
    protected static function primaryAssetFile(array $manifest): string
    {
        $assets = (array)($manifest['editor']['assets'] ?? []);
        $js = (array)($assets['js'] ?? []);
        if ($js && is_string($js[0] ?? null)) {
            return ltrim(str_replace('\\', '/', $js[0]), '/');
        }
        $css = (array)($assets['css'] ?? []);
        if ($css && is_string($css[0] ?? null)) {
            return ltrim(str_replace('\\', '/', $css[0]), '/');
        }
        if (!isset($assets['css']) && !isset($assets['js']) && $assets && is_string($assets[0] ?? null)) {
            return ltrim(str_replace('\\', '/', $assets[0]), '/');
        }
        return '';
    }

    /**
     * Whether a file is a public static asset.
     * @param string $relative
     * @return bool
     */
    protected static function isAssetFile(string $relative): bool
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || str_contains('/' . $relative, '/.')) {
            return false;
        }
        // Do not bring admin pages, templates, SQL or documentation files into public.
        $first = strtolower((string)strtok($relative, '/'));
        if (in_array($first, ['admin', 'view', 'views', 'template', 'templates', 'config', 'runtime'], true)) {
            return false;
        }
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        return in_array($ext, [
            'js', 'mjs', 'css', 'map', 'json', 'png', 'jpg', 'jpeg', 'gif', 'webp',
            'svg', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'html', 'htm', 'txt', 'xml',
        ], true);
    }

    /**
     * Recursively delete a directory; when the target itself is a symlink, delete only the link without following the target directory.
     * @param string $dir
     * @return bool
     */
    protected static function deleteDir(string $dir): bool
    {
        if (is_link($dir)) {
            return @unlink($dir);
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            $entries = [];
            foreach ($iterator as $file) {
                $entries[] = [
                    'path' => $file->getPathname(),
                    'link' => $file->isLink(),
                    'dir' => $file->isDir(),
                ];
            }
            // On Windows the iterator holds directory handles; release them all before deleting, otherwise rmdir fails.
            unset($file, $iterator);
            gc_collect_cycles();
            foreach ($entries as $entry) {
                if (!$entry['link'] && $entry['dir']) {
                    @rmdir($entry['path']);
                } else {
                    @unlink($entry['path']);
                }
            }
        } catch (\Throwable $e) {
            return false;
        }
        for ($i = 0; $i < 5; $i++) {
            if (@rmdir($dir)) {
                return true;
            }
            usleep(200000);
        }
        return false;
    }

    /**
     * Plugin asset directory URL.
     * @param string $name
     * @return string
     */
    public static function assetBase(string $name): string
    {
        return '/app/toolcms/editor/asset/' . rawurlencode($name) . '/';
    }

    /**
     * URL of a single asset inside a plugin.
     * @param string $name
     * @param string $file
     * @return string
     */
    public static function assetUrl(string $name, string $file): string
    {
        $file = trim(str_replace('\\', '/', $file), '/');
        $segments = array_map('rawurlencode', explode('/', $file));
        return self::assetBase($name) . implode('/', $segments);
    }

    /**
     * CSS/JS and front-end helper scripts of enabled editors.
     * @return string
     */
    public static function assetsHtml(): string
    {
        $request = function_exists('request') ? request() : null;
        if (is_object($request)) {
            $map = self::$assetsRequests ??= new \WeakMap();
            if (isset($map[$request])) {
                return '';
            }
            $map[$request] = true;
        }
        $html = '';
        foreach (self::editors() as $name => $editor) {
            // On the first render after enable, publish assets to public automatically, without depending on route registration.
            self::publishAssets($name);

            $assets = (array)$editor['assets'];
            $css = (array)($assets['css'] ?? []);
            $js = (array)($assets['js'] ?? []);
            // Support the shorthand where editor.assets is written directly as ['a.css', 'a.js'].
            if (!isset($assets['css']) && !isset($assets['js'])) {
                $css = [];
                $js = $assets;
            }
            foreach ($css as $file) {
                $html .= '<link rel="stylesheet" href="' . self::escape(self::assetUrl($name, (string)$file)) . '">' . "\n";
            }
            foreach ($js as $file) {
                $html .= '<script src="' . self::escape(self::assetUrl($name, (string)$file)) . '"></script>' . "\n";
            }
        }

        if ($html === '') {
            return '';
        }

        $html .= <<<'HTML'
<script>
window.ToolcmsEditors = window.ToolcmsEditors || {};
window.ToolcmsEditor = window.ToolcmsEditor || {
    getValue: function (id) {
        var item = window.ToolcmsEditors[id];
        if (item && typeof item.getValue === 'function') { return item.getValue(); }
        var el = document.getElementById(id);
        if (el && (el.tagName === 'TEXTAREA' || el.tagName === 'INPUT')) { return el.value; }
        var textarea = document.getElementById(id + '_textarea');
        return textarea ? textarea.value : '';
    },
    syncAll: function () {
        for (var key in window.ToolcmsEditors) {
            if (!Object.prototype.hasOwnProperty.call(window.ToolcmsEditors, key)) { continue; }
            var item = window.ToolcmsEditors[key];
            if (item && typeof item.sync === 'function') { item.sync(); }
        }
    }
};
</script>
HTML;
        return $html;
    }

    /**
     * Render an editor instance.
     * @param string $name Form name.
     * @param string $value Current value.
     * @param array $options id / editor / height / simple.
     * @return string
     */
    public static function renderEditor(string $name, string $value, array $options = []): string
    {
        $editorName = (string)($options['editor'] ?? '');
        if ($editorName === '') {
            $editorName = self::activeName();
        }
        $editors = self::editors();
        if ($editorName === '' || !isset($editors[$editorName])) {
            return self::fallback($name, $value, $options);
        }
        $class = (string)($editors[$editorName]['class'] ?? '');
        if ($class === '' || !class_exists($class) || !method_exists($class, 'render')) {
            return self::fallback($name, $value, $options);
        }
        return self::assetsHtml() . $class::render($name, $value, $options);
    }

    /**
     * Field control.
     * @param Field $field
     * @param mixed $value
     * @return string
     */
    public static function renderField(Field $field, $value): string
    {
        $editorName = (string)$field->option('editor', '');
        if ($editorName === '') {
            $editorName = self::activeName();
        }
        $editors = self::editors();
        if ($editorName === '' || !isset($editors[$editorName])) {
            return self::fallback('f_' . $field->name, (string)$value, [
                'id' => 'f_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string)$field->name),
            ]);
        }
        return self::renderEditor('f_' . $field->name, (string)$value, [
            'id' => 'f_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string)$field->name),
            'editor' => $editorName,
            'field' => true,
        ]);
    }

    /**
     * Plain multi-line text used when no editor plugin exists.
     * @param string $name
     * @param string $value
     * @param array $options
     * @return string
     */
    protected static function fallback(string $name, string $value, array $options = []): string
    {
        $id = (string)($options['id'] ?? preg_replace('/[^a-zA-Z0-9_]/', '_', $name));
        return '<textarea name="' . self::escape($name) . '" id="' . self::escape($id)
            . '" class="layui-textarea" rows="10">' . self::escape($value) . '</textarea>';
    }

    /**
     * HTML escaping.
     * @param string $value
     * @return string
     */
    protected static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
