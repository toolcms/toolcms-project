<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\Page;
use plugin\toolcms\app\service\ContentBinding;
use plugin\toolcms\app\service\Hook;
use plugin\toolcms\app\service\SmartyTemplate;

/**
 * 前台主题服务
 *
 * 主题目录：plugin/toolcms/themes/{主题名}/
 *   theme.php            主题元信息（name/description/author/version/engine）
 *   layout.blade.php     页面骨架（Blade 主题）
 *   layout.php           页面骨架（Smarty 语法主题，theme.php 里 engine => smarty）
 *   index/detail.blade.php  文章详情（Blade）
 *   index/list.blade.php    列表页（Blade）
 *   index/detail.php / index/list.php  同上，Smarty 语法主题用
 *   components/comment.blade.php 评论组件
 *
 * 主题静态资源：plugin/toolcms/public/themes/{主题名}/static/
 *   对应 URL /app/toolcms/themes/{主题名}/static/；复制主题时与模板一起同步。
 *
 * 控制器统一调用 render()，由主题的 engine 决定走 view() 还是 SmartyTemplate 编译；
 * 同一主题只能用一种语法，另一套模板文件不会被读取。
 *
 * 主题目录不在 app/view 下，因此模板名需要以 / 开头的绝对路径渲染：
 *   view('/' . ThemeService::base() . '/index/detail', ['themeBase' => ThemeService::base(), ...])
 * 模板内 @extends($themeBase . '/layout')、@include($themeBase . '/components/comment')。
 *
 * 当前启用主题写在 config/themes.json，每次渲染读取，
 * 切换后前台立即生效，不需要 restart。
 */
class ThemeService
{
    /**
     * 兜底主题
     */
    public const DEFAULT_THEME = 'default';

    /**
     * 当前主题缓存：常驻内存下 template 渲染一次要读好几次 themes.json，
     * 用文件 mtime 做失效判断，后台切换主题（写文件）后自动重读
     * @var string|null
     */
    protected static ?string $activeCache = null;

    /**
     * @var int
     */
    protected static int $activeCacheMtime = -1;

    /**
     * 主题根目录
     * @param string $name
     * @return string
     */
    public static function themePath(string $name = ''): string
    {
        $root = base_path() . '/plugin/toolcms/themes';
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * 主题公开静态资源根目录
     * 对应前台 URL /app/toolcms/themes/{主题名}/
     * @param string $name
     * @return string
     */
    public static function publicThemePath(string $name = ''): string
    {
        $root = base_path() . '/plugin/toolcms/public/themes';
        return $name === '' ? $root : $root . '/' . $name;
    }

    /**
     * 已安装主题清单
     * @return array [主题目录名 => 元信息]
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
     * 主题元信息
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
     * 主题是否可用（Blade 主题看 layout，平铺的 Smarty 主题看 header + footer）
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
        // 两种合法结构：带 layout 的骨架式主题；或模板全部平铺、用 {include file="header"}/{include file="footer"} 组合
        return is_file($path . '/layout.blade.php')
            || is_file($path . '/layout.php')
            || (is_file($path . '/theme.php') && is_file($path . '/header.php') && is_file($path . '/footer.php'));
    }

    /**
     * 模板引擎：theme.php 里写 'engine' => 'smarty' 声明 Smarty 语法主题，缺省为 blade
     * 旧值 'cms' 继续识别，避免已有主题升级后失效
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
     * 主题里是否存在某个模板（Blade 与 Smarty 两种命名都认）
     * 用于控制器判断：主题自带独立页面（搜索页/作者页/标签云/404）就渲染它，没有就回退到列表或默认行为。
     * @param string $path 相对主题根目录的模板名，如 index/search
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
            // 平铺模板：主题根目录存在同名文件（list.php / detail.php / 404.php ...）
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
     * 按内容的 theme 字段选择模板与主题
     *
     * - 留空：当前启用主题 + 默认模板
     * - 填已安装主题目录名：整页切换到该主题，默认模板不变
     * - 其他值：在当前主题内找模板，不带目录时补 index/ 前缀，
     *   同时兼容平铺模板（list-special.php / article-special.php）
     *
     * 找不到模板时回退到默认模板，避免内容因填错模板名打不开。
     *
     * @param string $defaultPath 默认模板，如 index/list
     * @param string|null $field 内容 theme 字段
     * @param string|null $baseTheme 当前启用主题，null 时自动读取
     * @return array{0:string,1:string} [主题名, 模板路径]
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

        // 直接填主题目录名：整个页面换主题，模板名沿用默认
        if (self::exists($field)) {
            if (self::has($defaultPath, $field)) {
                // Blade 主题若只有根目录平铺模板，渲染时改用文件名
                if (self::engine($field) !== 'smarty'
                    && !is_file(self::themePath($field) . '/' . $defaultPath . '.blade.php')
                    && is_file(self::themePath($field) . '/' . basename($defaultPath) . '.blade.php')) {
                    return [$field, basename($defaultPath)];
                }
                return [$field, $defaultPath];
            }
            return [$baseTheme, $defaultPath];
        }

        // 当前主题内的模板名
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
                // Blade 没有平铺模板回退，命中根目录同名文件时改用文件名本身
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
     * 渲染前台模板，按主题引擎自动选 Blade 或 Smarty 语法编译器
     * 输出前会经过 toolcms.front.output 钩子，插件可以在这里注入 meta/脚本/统计代码
     * @param string $path 相对主题根目录的模板名，如 index/list
     * @param array $data 模板变量
     * @param string|null $theme
     * @return \support\Response
     */
    public static function render(string $path, array $data = [], ?string $theme = null)
    {
        $theme = $theme === null ? self::active() : $theme;
        if (self::engine($theme) === 'smarty') {
            // 统一的可选变量：不同页面只提供各自数据，模板里共享 header/footer
            // 会把 $article/$page/$category/$tag 等写成统一 SEO 兜底，这里先给 null，避免未定义变量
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
            // 全局字段（后台「字段管理」→「全局字段」）挂到 $site.fields，模板统一从 $site 读取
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

            // 已发布的单页，供导航/页脚等模板统一读取：$site.pages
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

            // 当前请求的元信息：$site.canonical / $site.template / $site.path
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
            // 常用项平铺到 $site，模板直接写 {$site.canonical} / {$site.template} / {$site.path}
            $data['site']['canonical'] = $meta['canonical'];
            $data['site']['path'] = $meta['path'];
            $data['site']['url'] = $meta['url'];

            $result = response(SmartyTemplate::render($theme, $path, $data));
        } else {
            // Blade 主题同样注入全局字段与 canonical，模板可用 $site['fields']、$site['canonical']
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
     * 把全局字段映射成各主题长期沿用的 $site 键。
     * 主题 theme.php 只保留主题元信息和版式配置，站点身份、SEO、联系方式统一由全局字段提供。
     * 英文站优先取同名字段的 _en 版本。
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
     * 站点根地址：优先后台全局字段 domain，没填则退回当前请求的协议+域名
     * 支持填 example.com、www.example.com、//example.com、https://example.com 这几种写法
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
     * 交给插件过滤前台 HTML（toolcms.front.output）
     * @param \support\Response $result
     * @param string $path
     * @param array $data
     * @param string $theme
     * @return \support\Response
     */
    protected static function filterOutput($result, string $path, array $data, string $theme)
    {
        // 打标：该响应已走过插件过滤，全局中间件 FrontOutputFilter 据此跳过，避免二次注入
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
     * 当前启用主题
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
     * 切换主题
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
     * 复制主题：生成一份可编辑副本，默认不启用
     * @param string $from 源主题目录名
     * @param string $to 新主题目录名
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

        // 主题静态资源在 public/themes/{主题名}，复制主题时一起复制，保证副本可独立迁移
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

        // 副本内的资源前缀 /app/toolcms/themes/{源主题}/ 改为新主题名
        if (!self::rewriteThemePrefix($target, $from, $to)) {
            self::deleteDir($targetAssets);
            self::deleteDir($target);
            return [false, '复制完成但改写静态资源路径失败，请检查主题文件权限'];
        }

        // 副本的显示名加「副本」后缀，列表里不会出现两个同名主题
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
     * 删除主题：模板移入 themes/.trash，静态资源移入 themes/.trash-assets，可手工恢复
     * default 与当前启用主题不允许删除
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

        // 同时处理 public/themes/{主题名}，避免删除模板后留下无主静态资源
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
     * 复制后的主题是否还引用 public/themes 下的静态资源
     * 只看 php 模板，避免 README 里的路径示例造成误判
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
     * 递归改写副本里的主题静态资源前缀
     * themes/{from}/ -> themes/{to}/
     * @param string $dir 副本主题目录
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
     * 移动目录；跨盘或 rename 失败时退化为复制后删除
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
     * 递归复制目录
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
     * 递归删除目录（仅用于复制失败后的清理）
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
     * 主题设置文件
     * @return string
     */
    public static function settingFile(): string
    {
        return base_path() . '/plugin/toolcms/config/themes.json';
    }

    /**
     * 模板基准路径（相对项目根目录），供 view() 与模板内 @extends / @include 使用
     * @param string|null $theme
     * @return string
     */
    public static function base(?string $theme = null): string
    {
        return 'plugin/toolcms/themes/' . ($theme === null ? self::active() : $theme);
    }

    /**
     * 页面模板名，渲染时需在前面补 / 作为绝对路径
     * @param string $path 如 index/list
     * @param string|null $theme
     * @return string
     */
    public static function view(string $path, ?string $theme = null): string
    {
        return '/' . self::base($theme) . '/' . $path;
    }
}
