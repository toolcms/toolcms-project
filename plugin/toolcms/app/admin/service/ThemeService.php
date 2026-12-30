<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\Page;
use plugin\toolcms\app\service\ContentBinding;
use plugin\toolcms\app\service\Hook;
use plugin\toolcms\app\service\SmartyTemplate;

/**
 * Front-end theme service.
 *
 * Theme directory: plugin/toolcms/themes/{theme name}/
 *   theme.php            Theme metadata (name/description/author/version/engine)
 *   layout.blade.php     Page skeleton (Blade themes)
 *   layout.php           Page skeleton (Smarty-syntax themes, engine => smarty in theme.php)
 *   index/detail.blade.php  Article detail (Blade)
 *   index/list.blade.php    List page (Blade)
 *   index/detail.php / index/list.php  Same as above, used by Smarty-syntax themes
 *   components/comment.blade.php Comment component
 *
 * Theme static assets: plugin/toolcms/public/themes/{theme name}/static/
 *   Correspond to URL /app/toolcms/themes/{theme name}/static/; synced with templates when copying a theme.
 *
 * Controllers uniformly call render(), and the theme's engine decides whether to use view() or the SmartyTemplate compiler;
 * one theme can use only one syntax, and the other set of template files is never read.
 *
 * Theme directories are not under app/view, so template names must be rendered as absolute paths starting with /:
 *   view('/' . ThemeService::base() . '/index/detail', ['themeBase' => ThemeService::base(), ...])
 * In templates: @extends($themeBase . '/layout'), @include($themeBase . '/components/comment').
 *
 * The currently enabled theme is written to config/themes.json and read on every render;
 * switching takes effect on the front end immediately without a restart.
 */
class ThemeService
{
    /**
     * Fallback theme.
     */
    public const DEFAULT_THEME = 'default';

    /**
     * Current theme cache: under the resident memory, rendering a template reads themes.json several times;
     * use file mtime for invalidation, and re-read automatically after the admin switches theme (file write).
     * @var string|null
     */
    protected static ?string $activeCache = null;

    /**
     * @var int
     */
    protected static int $activeCacheMtime = -1;

    /**
     * Theme root directory.
     * @param string $name
     * @return string
     */
    public static function themePath(string $name = ''): string
    {
        $root = base_path() . '/plugin/toolcms/themes';
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * Root directory of theme public static assets.
     * Corresponds to the front-end URL /app/toolcms/themes/{theme name}/.
     * @param string $name
     * @return string
     */
    public static function publicThemePath(string $name = ''): string
    {
        $root = base_path() . '/plugin/toolcms/public/themes';
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * Installed theme list.
     * @return array [theme directory name => metadata]
     */
    public static function themes(): array
    {
        $root = self::themePath();
        if (!is_dir($root)) {
            return [];
        }
        $themes = [];
        foreach (scandir($root) as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!self::exists($name)) {
                continue;
            }
            $themes[$name] = self::info($name);
        }
        return $themes;
    }

    /**
     * Theme metadata.
     * @param string $name
     * @return array
     */
    public static function info(string $name): array
    {
        $default = [
            'name' => $name,
            'description' => '',
            'author' => '',
            'version' => '',
        ];
        $file = self::themePath($name) . '/theme.php';
        if (!is_file($file)) {
            return $default;
        }
        $config = include $file;
        if (!is_array($config)) {
            return $default;
        }
        return array_merge($default, $config);
    }

    /**
     * Whether a theme is usable (Blade themes check layout; flat Smarty themes check header + footer).
     * @param string $name
     * @return bool
     */
    public static function exists(string $name): bool
    {
        if ($name === '' || strpbrk($name, "./\\") !== false) {
            return false;
        }
        $path = self::themePath($name);
        if (!is_dir($path)) {
            return false;
        }
        // Two valid structures: a skeleton theme with layout; or a fully flat template set combined with {include file="header"}/{include file="footer"}.
        return is_file($path . '/layout.blade.php')
            || is_file($path . '/layout.php')
            || (is_file($path . '/theme.php') && is_file($path . '/header.php') && is_file($path . '/footer.php'));
    }

    /**
     * Template engine: set 'engine' => 'smarty' in theme.php to declare a Smarty-syntax theme; defaults to blade.
     * The legacy value 'cms' is still recognized so existing themes keep working after upgrade.
     * @param string|null $theme
     * @return string blade | smarty
     */
    public static function engine(?string $theme = null): string
    {
        $info = self::info($theme === null ? self::active() : $theme);
        $engine = isset($info['engine']) ? strtolower(trim((string)$info['engine'])) : 'blade';
        return in_array($engine, ['smarty', 'cms'], true) ? 'smarty' : 'blade';
    }

    /**
     * Whether a template exists in the theme (both Blade and Smarty naming are recognized).
     * Used by controllers to decide: if the theme ships its own page (search/author/tag cloud/404), render it; otherwise fall back to the list or default behavior.
     * @param string $path Template name relative to the theme root, e.g. index/search
     * @param string|null $theme
     * @return bool
     */
    public static function has(string $path, ?string $theme = null): bool
    {
        $theme = $theme === null ? self::active() : $theme;
        if (!self::exists($theme)) {
            return false;
        }
        $rel = ltrim(str_replace('\\', '/', $path), '/');
        $rel = (string) preg_replace('/\.(php|blade\.php)$/', '', $rel);
        $dir = self::themePath($theme);
        if (self::engine($theme) === 'smarty') {
            if (is_file($dir . '/' . $rel . '.php')) {
                return true;
            }
            // Flat templates: a file with the same name exists in the theme root (list.php / detail.php / 404.php ...).
            $flat = basename($rel);
            return $flat !== $rel && is_file($dir . '/' . $flat . '.php');
        }
        $blade = $dir . '/' . $rel . '.blade.php';
        if (is_file($blade)) {
            return true;
        }
        $flat = basename($rel);
        return $flat !== $rel && is_file($dir . '/' . $flat . '.blade.php');
    }

    /**
     * Choose template and theme by the content's theme field.
     *
     * - Empty: current enabled theme + default template.
     * - An installed theme directory name: switch the whole page to that theme, default template unchanged.
     * - Other values: find the template within the current theme; without a directory, prepend the index/ prefix;
     *   flat templates are also supported (list-special.php / article-special.php).
     *
     * Fall back to the default template when not found, so content does not fail to open due to a wrong template name.
     *
     * @param string $defaultPath Default template, e.g. index/list
     * @param string|null $field Content theme field.
     * @param string|null $baseTheme Currently enabled theme; read automatically when null.
     * @return array{0:string,1:string} [theme name, template path]
     */
    public static function resolveContentTemplate(string $defaultPath, $field, ?string $baseTheme = null): array
    {
        $baseTheme = $baseTheme === null ? self::active() : $baseTheme;
        $defaultPath = trim(str_replace('\\', '/', $defaultPath), '/');
        $defaultPath = (string) preg_replace('/\.(blade\.php|php)$/i', '', $defaultPath);
        if ($defaultPath === '') {
            $defaultPath = 'index/list';
        }

        $field = ContentBinding::theme($field);
        if ($field === '') {
            return [$baseTheme, $defaultPath];
        }

        // Fill in the theme directory name directly: the whole page switches theme while template names keep the defaults.
        if (self::exists($field)) {
            if (self::has($defaultPath, $field)) {
                // When a Blade theme has only flat templates in the root directory, use the file name at render time.
                if (self::engine($field) !== 'smarty'
                    && !is_file(self::themePath($field) . '/' . $defaultPath . '.blade.php')
                    && is_file(self::themePath($field) . '/' . basename($defaultPath) . '.blade.php')) {
                    return [$field, basename($defaultPath)];
                }
                return [$field, $defaultPath];
            }
            return [$baseTheme, $defaultPath];
        }

        // Template names within the current theme.
        $rel = $field;
        $prefix = 'plugin/toolcms/themes/' . $baseTheme . '/';
        if (strpos($rel, $prefix) === 0) {
            $rel = substr($rel, strlen($prefix));
        }
        $candidates = [];
        if (strpos($rel, 'index/') === 0) {
            $candidates[] = $rel;
        } else {
            $candidates[] = 'index/' . $rel;
            $candidates[] = $rel;
        }
        foreach ($candidates as $candidate) {
            if (self::has($candidate, $baseTheme)) {
                // Blade has no flat-template fallback; when a same-named file in the root directory is hit, use the file name itself.
                if (self::engine($baseTheme) !== 'smarty'
                    && !is_file(self::themePath($baseTheme) . '/' . $candidate . '.blade.php')
                    && is_file(self::themePath($baseTheme) . '/' . basename($candidate) . '.blade.php')) {
                    return [$baseTheme, basename($candidate)];
                }
                return [$baseTheme, $candidate];
            }
        }
        return [$baseTheme, $defaultPath];
    }

    /**
     * Render a front-end template, automatically choosing the Blade or Smarty compiler by theme engine.
     * Before output it passes through the toolcms.front.output hook, where plugins can inject meta/scripts/statistics code.
     * @param string $path Template name relative to the theme root, e.g. index/list
     * @param array $data Template variables
     * @param string|null $theme
     * @return \support\Response
     */
    public static function render(string $path, array $data = [], ?string $theme = null)
    {
        $theme = $theme === null ? self::active() : $theme;
        if (self::engine($theme) === 'smarty') {
            // Unified optional variables: each page provides only its own data while templates share the header/footer.
            // It writes unified SEO fallbacks for $article/$page/$category/$tag etc.; give null first to avoid undefined-variable errors.
            $data += [
                'article' => null,
                'page' => null,
                'category' => null,
                'tag' => null,
                'prevArticle' => null,
                'nextArticle' => null,
                'relatedArticles' => [],
                'comments' => [],
                'tags' => [],
                'categories' => [],
                'categoryTree' => [],
                'pageFieldRows' => [],
                'listTitle' => '',
                'metaTitle' => '',
                'listKind' => '',
                'listDescription' => '',
                'listKeyword' => '',
                'listCount' => 0,
                'isHome' => false,
            ];
            $data['site'] = $data['site'] ?? self::info($theme);
            // Global fields (Admin "Field Management" -> "Global Fields") are attached to $site.fields; templates read them uniformly from $site.
            try {
                $globalFields = FieldService::values('global', 0);
            } catch (\Throwable $e) {
                $globalFields = [];
            }
            $data['site']['fields'] = $globalFields;
            self::mergeGlobalSiteFields($data['site'], $globalFields);
            $data['site']['domain'] = (string)($globalFields['domain'] ?? '');
            $data['site']['home_url'] = toolcms_home_url();
            $data['site']['tag_base'] = toolcms_front_url('/tags');
            $data['site']['author_base'] = toolcms_front_url('/author');
            $data['site']['search_base'] = toolcms_front_url('/search');
            $data['site']['member_base'] = '/app/toolcms/member';
            $siteUrl = self::normalizeDomain($data['site']['domain']);
            $data['site']['site_url'] = $siteUrl;

            // Published single pages, read uniformly by navigation/footer templates: $site.pages
            try {
                $data['site']['pages'] = Page::where('status', 1)
                    ->orderBy('sort', 'desc')
                    ->orderBy('id', 'asc')
                    ->get()
                    ->map(function (Page $page) {
                        return [
                            'id' => (int) $page->id,
                            'title' => (string) $page->title,
                            'slug' => (string) $page->slug,
                            'link' => $page->link(),
                        ];
                    })
                    ->all();
            } catch (\Throwable $e) {
                $data['site']['pages'] = [];
            }

            // Metadata of the current request: $site.canonical / $site.template / $site.path
            $urlPath = '/' . ltrim((string)request()->path(), '/');
            $meta = is_array($data['site']['meta'] ?? null) ? $data['site']['meta'] : [];
            if (empty($meta['title'])) {
                $meta['title'] = (string)($data['title'] ?? '');
            }
            $meta['path'] = (string)($meta['path'] ?? $urlPath);
            if (!empty($data['canonical'])) {
                $meta['path'] = (string)$data['canonical'];
            }
            $meta['url'] = $meta['path'];
            $meta['theme'] = (string)($meta['theme'] ?? $theme);
            $meta['canonical'] = preg_match('#^https?://#i', $meta['path'])
                ? $meta['path']
                : $siteUrl . '/' . ltrim($meta['path'], '/');
            $data['site']['meta'] = $meta;
            // Flatten common items into $site so templates can write {$site.canonical} / {$site.template} / {$site.path} directly.
            $data['site']['canonical'] = $meta['canonical'];
            $data['site']['path'] = $meta['path'];
            $data['site']['url'] = $meta['url'];

            $result = response(SmartyTemplate::render($theme, $path, $data));
        } else {
            // Blade themes also receive global fields and canonical; templates can use $site['fields'], $site['canonical'].
            $data['site'] = $data['site'] ?? self::info($theme);
            try {
                $globalFields = FieldService::values('global', 0);
            } catch (\Throwable $e) {
                $globalFields = [];
            }
            $data['site']['fields'] = $globalFields;
            self::mergeGlobalSiteFields($data['site'], $globalFields);
            $data['site']['domain'] = (string)($globalFields['domain'] ?? '');
            $data['site']['site_url'] = self::normalizeDomain($data['site']['domain']);
            $urlPath = '/' . ltrim((string)request()->path(), '/');
            $meta = is_array($data['site']['meta'] ?? null) ? $data['site']['meta'] : [];
            if (empty($meta['title'])) {
                $meta['title'] = (string)($data['title'] ?? '');
            }
            $meta['path'] = (string)($meta['path'] ?? $urlPath);
            if (!empty($data['canonical'])) {
                $meta['path'] = (string)$data['canonical'];
            }
            $meta['canonical'] = preg_match('#^https?://#i', $meta['path'])
                ? $meta['path']
                : $data['site']['site_url'] . '/' . ltrim($meta['path'], '/');
            $data['site']['meta'] = $meta;
            $data['site']['canonical'] = $meta['canonical'];
            $result = view(self::view($path, $theme), $data);
        }
        return self::filterOutput($result, $path, $data, $theme);
    }

    /**
     * Map global fields to the $site keys long used by each theme.
     * theme.php keeps only theme metadata and layout configuration; site identity, SEO and contact info are uniformly provided by global fields.
     * For English sites, the _en version of the same-named field takes precedence.
     *
     * @param array $site
     * @param array $fields
     * @return void
     */
    protected static function mergeGlobalSiteFields(array &$site, array $fields): void
    {
        $lang = strtolower((string)($site['lang_code'] ?? $site['lang'] ?? ''));
        $suffix = ($lang === 'en' || str_starts_with($lang, 'en-')) ? '_en' : '';

        $pick = static function (string $name, bool $allowFallback = true) use ($fields, $suffix): string {
            $key = $name . $suffix;
            $value = trim((string)($fields[$key] ?? ''));
            if ($value === '' && $suffix !== '' && $allowFallback) {
                $value = trim((string)($fields[$name] ?? ''));
            }
            return $value;
        };

        $map = [
            'brand' => 'title',
            'sitename' => 'sitename',
            'title' => 'title',
            'description' => 'description',
            'keywords' => 'keywords',
            'email' => 'contact_email',
            'phone' => 'contact_phone',
            'wechat' => 'contact_wechat',
            'qq' => 'qq',
            'beian' => 'icp',
            'address' => 'contact_address',
            'bottomcode' => 'bottomcode',
            'about' => 'aboutus',
        ];
        foreach ($map as $siteKey => $fieldName) {
            $value = $pick($fieldName, !in_array($fieldName, ['sitename', 'title', 'description', 'keywords'], true));
            if ($value === '' && in_array($siteKey, ['brand', 'title'], true)) {
                $value = $pick('sitename', false);
            }
            if ($value !== '') {
                $site[$siteKey] = $value;
            }
        }
    }

    /**
     * Site root URL: prefer the admin global field domain; when empty, fall back to the current request scheme + host.
     * Supports example.com, www.example.com, //example.com and https://example.com.
     * @param string $domain
     * @return string
     */
    protected static function normalizeDomain(string $domain): string
    {
        $domain = trim($domain);
        $scheme = strtolower(trim(explode(',', (string)request()->header('x-forwarded-proto', 'http'))[0]));
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'http';
        }
        if ($domain === '') {
            $domain = $scheme . '://' . request()->host();
        } elseif (strpos($domain, '//') === 0) {
            $domain = $scheme . ':' . $domain;
        } elseif (!preg_match('#^https?://#i', $domain)) {
            $domain = $scheme . '://' . $domain;
        }
        return rtrim($domain, '/');
    }

    /**
     * Hand the front-end HTML to plugin filtering (toolcms.front.output).
     * @param \support\Response $result
     * @param string $path
     * @param array $data
     * @param string $theme
     * @return \support\Response
     */
    protected static function filterOutput($result, string $path, array $data, string $theme)
    {
        // Marker: this response has already passed plugin filtering; the global middleware FrontOutputFilter skips it based on this to avoid duplicate injection.
        if (method_exists($result, 'withHeader')) {
            $result->withHeader('X-Toolcms-Rendered', '1');
        }
        if (!Hook::has('toolcms.front.output')) {
            return $result;
        }
        $html = (string)$result->rawBody();
        $context = [
            'theme' => $theme,
            'template' => $path,
            'data' => $data,
            'url' => '/' . ltrim((string)request()->path(), '/'),
        ];
        $filtered = Hook::filter('toolcms.front.output', $html, $context);
        if (is_string($filtered) && $filtered !== $html) {
            $result->withBody($filtered);
        }
        return $result;
    }

    /**
     * Currently enabled theme.
     * @return string
     */
    public static function active(): string
    {
        $file = self::settingFile();
        $mtime = is_file($file) ? (int)filemtime($file) : 0;
        if (self::$activeCache !== null && self::$activeCacheMtime === $mtime) {
            return self::$activeCache;
        }
        $name = '';
        if (is_file($file)) {
            $data = json_decode((string)file_get_contents($file), true);
            if (is_array($data) && isset($data['active'])) {
                $name = (string)$data['active'];
            }
        }
        if (self::exists($name)) {
            return self::$activeCache = $name;
        }
        if (self::exists(self::DEFAULT_THEME)) {
            return self::$activeCache = self::DEFAULT_THEME;
        }
        foreach (array_keys(self::themes()) as $theme) {
            return self::$activeCache = $theme;
        }
        return self::$activeCache = self::DEFAULT_THEME;
    }

    /**
     * Switch theme.
     * @param string $name
     * @return bool
     */
    public static function setActive(string $name): bool
    {
        if (!self::exists($name)) {
            return false;
        }
        $file = self::settingFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $result = file_put_contents($file, json_encode(['active' => $name], JSON_UNESCAPED_UNICODE));
        self::$activeCache = null;
        self::$activeCacheMtime = -1;
        return $result !== false;
    }

    /**
     * Copy a theme: generate an editable copy that is not enabled by default.
     * @param string $from Source theme directory name.
     * @param string $to New theme directory name.
     * @return array [bool $ok, string $msg]
     */
    public static function copy(string $from, string $to): array
    {
        if (!self::exists($from)) {
            return [false, '源主题不存在或缺少模板骨架'];
        }
        $to = strtolower(trim($to));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,29}$/', $to)) {
            return [false, '目录名只能用 2-30 位小写字母、数字、下划线或中划线'];
        }
        if ($to === $from) {
            return [false, '新目录名不能和源主题相同'];
        }
        if ($to === self::DEFAULT_THEME) {
            return [false, 'default 是兜底目录名，不能占用'];
        }
        $target = self::themePath($to);
        if (is_dir($target) || is_file($target)) {
            return [false, '目录「' . $to . '」已存在，换个名字'];
        }

        // Theme static assets live in public/themes/{theme name}; copy them together when duplicating a theme so the copy stays independently movable.
        $sourceAssets = self::publicThemePath($from);
        $targetAssets = self::publicThemePath($to);
        $hasAssets = is_dir($sourceAssets);
        if (is_dir($targetAssets) || is_file($targetAssets)) {
            return [false, '静态资源目录 public/themes/' . $to . ' 已存在，换个名字'];
        }
        if (!$hasAssets && self::themeReferencesAssets($from, $from)) {
            return [false, '源主题模板引用了 public/themes/' . $from . '，但该静态资源目录不存在'];
        }

        if (!self::copyDir(self::themePath($from), $target)) {
            self::deleteDir($target);
            return [false, '复制失败，请检查 plugin/toolcms/themes 目录权限'];
        }

        if ($hasAssets && !self::copyDir($sourceAssets, $targetAssets)) {
            self::deleteDir($targetAssets);
            self::deleteDir($target);
            return [false, '复制静态资源失败，请检查 plugin/toolcms/public/themes 目录权限'];
        }

        // Rewrite the asset prefix /app/toolcms/themes/{source theme}/ inside the copy to the new theme name.
        if (!self::rewriteThemePrefix($target, $from, $to)) {
            self::deleteDir($targetAssets);
            self::deleteDir($target);
            return [false, '复制完成但改写静态资源路径失败，请检查主题文件权限'];
        }

        // Append a "copy" suffix to the copy's display name so two same-named themes do not appear in the list.
        $label = trim((string)(self::info($from)['name'] ?? '')) ?: $from;
        $themeFile = $target . '/theme.php';
        if (is_file($themeFile)) {
            $content = (string)file_get_contents($themeFile);
            $content = (string)preg_replace(
                "/'name'\s*=>\s*'[^']*'/",
                "'name' => '" . str_replace("'", "\\'", $label . ' 副本') . "'",
                $content,
                1
            );
            if (@file_put_contents($themeFile, $content) === false) {
                self::deleteDir($targetAssets);
                self::deleteDir($target);
                return [false, '写入副本主题信息失败，请检查主题文件权限'];
            }
        }

        $msg = '已复制为「' . $to . '」，改完样式后在列表里启用它';
        if ($hasAssets) {
            $msg .= '；静态资源已同步到 public/themes/' . $to;
        }
        return [true, $msg];
    }

    /**
     * Delete a theme: templates are moved to themes/.trash and static assets to themes/.trash-assets, and can be restored manually.
     * The default theme and the currently enabled theme cannot be deleted.
     * @param string $name
     * @return array [bool $ok, string $msg]
     */
    public static function remove(string $name): array
    {
        if ($name === self::DEFAULT_THEME) {
            return [false, 'default 是兜底主题，不能删除'];
        }
        if ($name === self::active()) {
            return [false, '这个主题正在使用，请先切换到其他主题再删'];
        }
        if (!self::exists($name)) {
            return [false, '主题不存在或缺少模板骨架'];
        }
        $trash = self::themePath('.trash');
        if (!is_dir($trash) && !mkdir($trash, 0755, true) && !is_dir($trash)) {
            return [false, '无法创建回收目录 themes/.trash，请检查目录权限'];
        }
        $stamp = date('Ymd-His');
        $dest = $trash . '/' . $name . '-' . $stamp;
        if (is_dir($dest) || is_file($dest)) {
            return [false, '回收目录已有同名快照，稍后再试'];
        }

        // Also handle public/themes/{theme name} to avoid leaving orphaned static assets after templates are deleted.
        $sourceAssets = self::publicThemePath($name);
        $hasAssets = is_dir($sourceAssets);
        $assetsDest = '';
        if ($hasAssets) {
            $assetsTrash = self::themePath('.trash-assets');
            if (!is_dir($assetsTrash) && !mkdir($assetsTrash, 0755, true) && !is_dir($assetsTrash)) {
                return [false, '无法创建回收目录 themes/.trash-assets，请检查目录权限'];
            }
            $assetsDest = $assetsTrash . '/' . $name . '-' . $stamp;
            if (is_dir($assetsDest) || is_file($assetsDest)) {
                return [false, '静态资源回收目录已有同名快照，稍后再试'];
            }
        }

        if (!self::moveDir(self::themePath($name), $dest)) {
            return [false, '移入回收站失败，请检查目录权限'];
        }

        if ($hasAssets && !self::moveDir($sourceAssets, $assetsDest)) {
            $rolledBack = self::moveDir($dest, self::themePath($name));
            if ($rolledBack) {
                return [false, '静态资源移入回收站失败，主题未删除，请检查 public/themes 目录权限'];
            }
            return [false, '静态资源移入回收站失败，模板已暂存在 themes/.trash/' . basename($dest) . '，请手工恢复'];
        }

        $msg = '已移入回收站 themes/.trash/' . basename($dest);
        if ($hasAssets) {
            $msg .= '，静态资源移入 themes/.trash-assets/' . basename($assetsDest);
        }
        $msg .= '。恢复时把模板移回 themes/';
        if ($hasAssets) {
            $msg .= '，静态资源移回 public/themes/';
        }
        $msg .= ' 并改回原名。';
        return [true, $msg];
    }

    /**
     * Whether the copied theme still references static assets under public/themes.
     * Only PHP templates are inspected to avoid false positives from path examples in README.
     * @param string $theme
     * @param string $assetTheme
     * @return bool
     */
    private static function themeReferencesAssets(string $theme, string $assetTheme): bool
    {
        $dir = self::themePath($theme);
        if (!is_dir($dir)) {
            return false;
        }
        $items = scandir($dir);
        if ($items === false) {
            return false;
        }
        $needles = [
            'themes/' . $assetTheme . '/',
            'themes\\' . $assetTheme . '\\',
        ];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                if (self::themeReferencesAssets($theme . '/' . $item, $assetTheme)) {
                    return true;
                }
                continue;
            }
            if (strtolower((string)pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            $content = @file_get_contents($path);
            if ($content === false) {
                continue;
            }
            foreach ($needles as $needle) {
                if (strpos($content, $needle) !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Recursively rewrite theme asset prefixes inside a copy.
     * themes/{from}/ -> themes/{to}/
     * @param string $dir Copied theme directory.
     * @param string $from
     * @param string $to
     * @return bool
     */
    private static function rewriteThemePrefix(string $dir, string $from, string $to): bool
    {
        $items = scandir($dir);
        if ($items === false) {
            return false;
        }
        $fromSlash = 'themes/' . $from . '/';
        $toSlash = 'themes/' . $to . '/';
        $fromBackslash = 'themes\\' . $from . '\\';
        $toBackslash = 'themes\\' . $to . '\\';
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                if (!self::rewriteThemePrefix($path, $from, $to)) {
                    return false;
                }
                continue;
            }
            $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($ext, ['php', 'md', 'json', 'html', 'htm', 'css', 'js', 'txt', 'xml', 'svg'], true)) {
                continue;
            }
            $content = @file_get_contents($path);
            if ($content === false) {
                return false;
            }
            $newContent = str_replace(
                [$fromSlash, $fromBackslash],
                [$toSlash, $toBackslash],
                $content
            );
            if ($newContent === $content) {
                continue;
            }
            if (@file_put_contents($path, $newContent) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Move a directory; across disks or when rename fails, fall back to copy then delete.
     * @param string $src
     * @param string $dst
     * @return bool
     */
    private static function moveDir(string $src, string $dst): bool
    {
        if (!is_dir($src)) {
            return false;
        }
        if (@rename($src, $dst)) {
            return true;
        }
        if (!self::copyDir($src, $dst)) {
            self::deleteDir($dst);
            return false;
        }
        return self::deleteDir($src);
    }

    /**
     * Recursively copy a directory.
     * @param string $src
     * @param string $dst
     * @return bool
     */
    private static function copyDir(string $src, string $dst): bool
    {
        if (!is_dir($dst) && !mkdir($dst, 0755, true) && !is_dir($dst)) {
            return false;
        }
        $items = scandir($src);
        if ($items === false) {
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $src . '/' . $item;
            $to = $dst . '/' . $item;
            if (is_dir($from)) {
                if (!self::copyDir($from, $to)) {
                    return false;
                }
            } elseif (!@copy($from, $to)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Recursively delete a directory (only used for cleanup after a failed copy).
     * @param string $dir
     * @return bool
     */
    private static function deleteDir(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }
        $items = scandir($dir);
        if ($items === false) {
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                self::deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        return @rmdir($dir);
    }

    /**
     * Theme settings file.
     * @return string
     */
    public static function settingFile(): string
    {
        return base_path() . '/plugin/toolcms/config/themes.json';
    }

    /**
     * Base path for templates (relative to the project root), used by view() and by @extends / @include inside templates.
     * @param string|null $theme
     * @return string
     */
    public static function base(?string $theme = null): string
    {
        return 'plugin/toolcms/themes/' . ($theme === null ? self::active() : $theme);
    }

    /**
     * Page template name; a leading / must be prepended at render time to make it an absolute path.
     * @param string $path e.g. index/list
     * @param string|null $theme
     * @return string
     */
    public static function view(string $path, ?string $theme = null): string
    {
        return '/' . self::base($theme) . '/' . $path;
    }
}
