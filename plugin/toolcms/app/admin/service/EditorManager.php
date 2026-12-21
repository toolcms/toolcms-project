<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\Field;
use plugin\toolcms\app\service\PluginLoader;

/**
 * TOOLCMS 内容编辑器统一入口。
 *
 * 编辑器由 TOOLCMS 插件提供：插件清单 type=editor，并声明 editor.assets，
 * 插件类实现静态 render(string $name, string $value, array $options): string。
 *
 * - 已启用的编辑器插件才会出现在字段类型“富文本编辑器”的可选列表里
 * - Markdown 也由 markdown 插件提供，不再内置到 EditorManager
 * - 启用的编辑器插件按目录顺序取第一个作为默认内容编辑器；都未启用时退回普通文本域
 * - 编辑器静态资源在启用/首次渲染时自动发布到 plugin/toolcms/public/editor/asset/{插件}/，
 *   停用或卸载时自动删除；发布失败时才回退到 EditorAssetController 的虚拟路由
 */
class EditorManager
{
    /**
     * 已输出过资源的请求对象，避免同一页面重复引入
     * @var \WeakMap|null
     */
    protected static ?\WeakMap $assetsRequests = null;

    /**
     * 本次进程内已确认发布完成的编辑器
     * @var array<string, bool>
     */
    protected static array $assetsPublished = [];

    /**
     * 已启用的编辑器插件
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
     * 是否存在已启用的编辑器插件
     * @return bool
     */
    public static function hasEditors(): bool
    {
        return self::editors() !== [];
    }

    /**
     * 字段编辑页的编辑器下拉选项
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
     * 当前默认内容编辑器插件名；没有启用任何编辑器插件时返回空字符串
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
     * 当前内容编辑器信息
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
     * 写入默认内容编辑器，供插件启用时切换
     * @param string $name 编辑器插件目录名
     * @return bool
     */
    public static function setActive(string $name): bool
    {
        $file = base_path() . '/plugin/toolcms/config/editor.php';
        $content = "<?php\n\nreturn " . var_export(['active' => $name], true) . ";\n";
        return @file_put_contents($file, $content) !== false;
    }

    /**
     * 当前是否使用 Markdown 编辑器插件
     * @return bool
     */
    public static function isMarkdown(): bool
    {
        $info = self::activeInfo();
        return !empty($info['is_markdown']);
    }

    /**
     * 编辑器静态资源的公开目录。
     *
     * URL /app/toolcms/... 在 Webman 里映射到 plugin/toolcms/public，
     * 所以这里必须发布到插件自己的 public，而不是站点根 public/app/toolcms。
     *
     * @param string $name
     * @return string
     */
    public static function assetsPath(string $name): string
    {
        return public_path('', 'toolcms') . '/editor/asset/' . $name;
    }

    /**
     * 把编辑器插件里的静态文件发布到 public，供 Webman 直接作为静态文件返回。
     *
     * 生产环境要点：
     * - 目标目录是 plugin/toolcms/public，不是站点根 public
     * - 先写临时目录，成功后再原子替换，避免并发请求读到半套资源
     * - 用文件锁串行化发布/清理，避免多 worker 同时删除或复制
     * - 签名包含每个资源文件的 mtime + 大小，插件只改 js 不升版本也能刷新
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
            // 拿到锁后先清掉上次进程中断留下的临时目录，避免 Windows 下越积越多
            foreach ((array)glob($assetsDir . '/.' . $name . '.publish-*') as $stale) {
                if (is_dir($stale)) {
                    self::deleteDir($stale);
                }
            }

            // 拿到锁后重新检查，避免另一个 worker 已经发布完成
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

            // Windows 下目录迭代器仍持有句柄时，rename 子目录会失败；先释放再替换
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

            // 先备份旧目录，再替换；替换失败时把旧目录还原，页面不会读到半套资源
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
     * 删除已发布的编辑器静态资源（停用 / 卸载 / 删除插件时调用）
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
     * 发布/清理共用的文件锁。
     * 放在 runtime 下，不进入 public，也不会被当成静态资源访问。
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
     * 资源签名：版本 + 每个可公开文件的 mtime/size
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
     * 清单里声明的第一个 js/css，用来快速判断资源是否还在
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
     * 是否属于可公开的静态资源
     * @param string $relative
     * @return bool
     */
    protected static function isAssetFile(string $relative): bool
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || str_contains('/' . $relative, '/.')) {
            return false;
        }
        // 不把后台页面、模板、SQL、说明文件带进 public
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
     * 递归删除目录；目标本身是软链接时只删链接，不跟进目标目录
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
            // Windows 下迭代器会持有目录句柄，先全部释放再删除，否则 rmdir 会失败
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
     * 插件资源目录 URL
     * @param string $name
     * @return string
     */
    public static function assetBase(string $name): string
    {
        return '/app/toolcms/editor/asset/' . rawurlencode($name) . '/';
    }

    /**
     * 插件内单个资源 URL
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
     * 已启用编辑器的 CSS/JS 与前端辅助脚本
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
            // 启用后首次渲染时自动把资源发布到 public，不依赖路由是否已注册
            self::publishAssets($name);

            $assets = (array)$editor['assets'];
            $css = (array)($assets['css'] ?? []);
            $js = (array)($assets['js'] ?? []);
            // 兼容 editor.assets 直接写成 ['a.css', 'a.js'] 的简写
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
     * 渲染一个编辑器实例
     * @param string $name 表单 name
     * @param string $value 当前值
     * @param array $options id / editor / height / simple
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
     * 字段控件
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
     * 无编辑器插件时的普通多行文本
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
     * HTML 转义
     * @param string $value
     * @return string
     */
    protected static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
