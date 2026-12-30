<?php

namespace plugin\toolcms\app\service;

/**
 * Cross-app "page TDK" center (a generic capability decoupled from specific business plugins).
 *
 * Design goals:
 *  - Let every sibling tool_* app configure title / keywords / description centrally in the toolcms admin by
 *    "template file name / page signature / URL identifier", just like tool_hanxue;
 *  - Rules are stored centrally in plugin/toolcms/data/tdk/{app}.json (no database table changes; compatible with MySQL 5.7 and fresh installs);
 *  - Each app may declare page groups, placeholders and factory-default rules in its own config/tdk.php; without declarations the fallback pages group is used,
 *    and template file names under app/view and app/theme are auto-scanned as matching-candidate hints;
 *  - The front end uses a thin integration of "unified rules first / per-field override, falling back to each app's original SEO logic when unconfigured", guaranteeing zero behavior change and easy rollback at any time.
 *
 * Resident-process notes:
 *  - This class keeps no cross-request static cache. webman is a resident process that may run multiple workers, and rules may be written by the admin, CLI or import in any
 *    process; reading the small JSON every time (OS file cache + OPcache also apply to PHP manifests) avoids stale in-process caches.
 *
 * Matching rules (consistent with the verified hanxue implementation):
 *  1) Exact match: candidate identifiers (template file name first; may carry .htm/.html/.php suffixes, normalized automatically when matching) are searched in the caller's
 *     order; the first field in the group whose name matches exactly wins;
 *  2) Path substring match: when name starts with "/", it matches if the current URI contains that string (used for URL-fragment configuration);
 *  3) Placeholders: {key} in rule text is replaced by the same-key variable passed by the caller; the built-in {webname} can fall back to aliases such as sitename.
 *
 * Security:
 *  - App names / group names / rule keys all pass whitelist validation to prevent path traversal;
 *  - This class only performs template replacement and returns "unescaped text". When apply() writes into each app's existing $seo/$pageTitle arrays,
 *    escaping is the responsibility of the existing htmlspecialchars output points in each app's header; string-rendering apps should use headHtml(),
 *    which applies htmlspecialchars uniformly before concatenating <title>/<meta>.
 *
 * Integration example (at each app's existing SEO convergence point, e.g. MarketService::seo() / seo() / where SxView is assembled):
 *   \plugin\toolcms\app\service\SeoTdk::apply(
 *       $seo, 'tool_jinjia', 'pages',
 *       [$signame],
 *       ['sitename' => $cfg['sitename']] + $replacements
 *   );
 */
class SeoTdk
{
    /** App directory prefix. */
    public const APP_PREFIX = 'tool_';

    /** Fallback group key when no group is declared. */
    public const DEFAULT_GROUP = 'pages';

    /**
     * Apps excluded from the unified center (currently empty: tool_hanxue has been unified, with its 14 models included as separate groups).
     * The constant and the filter branch in apps()/prefixCandidates() are kept so individual apps can be excluded on demand later.
     */
    public const EXCLUDED_APPS = [];

    /**
     * In-process read-only manifest cache: config/tdk.php and the template file list do not change during the worker lifetime
     * (code/templates update on deploy and worker restart; the Linux online monitor reloads, on local Windows a restart is enough).
     * Note: custom rule JSON (loadCustom) is deliberately NOT cached, so writes from admin/CLI/import are visible to the front end immediately across processes.
     *
     * @var array<string,array<string,mixed>>
     */
    protected static array $manifestCache = [];

    /** @var array<string,array<int,string>> */
    protected static array $templatesCache = [];

    /**
     * Apps already handled in this request through explicit integration points (apply / applyToVars / applyHtml).
     * The global fallback middleware skips them based on this, avoiding duplicate or mutually overriding matches with each app's precise template-name/signature rules.
     * resetHandled() is called by the fallback middleware at request start, so nothing persists across requests in the resident process.
     *
     * @var array<string,true>
     */
    protected static array $handledApps = [];

    // ==================================================================
    // Path
    // ==================================================================

    /** plugin/toolcms root directory. */
    public static function toolcmsRoot(): string
    {
        return dirname(__DIR__, 2); // app/service -> app -> toolcms
    }

    /** Plugin root directory. */
    public static function pluginRoot(): string
    {
        return dirname(__DIR__, 3); // service -> app -> toolcms -> plugin
    }

    /** Custom-rule data directory. */
    public static function dataDir(): string
    {
        return self::toolcmsRoot() . '/data/tdk';
    }

    protected static function dataFile(string $app): string
    {
        return self::dataDir() . '/' . $app . '.json';
    }

    public static function isValidApp(string $app): bool
    {
        return (bool) preg_match('/^tool_[a-z0-9_]{1,40}$/', $app);
    }

    public static function isValidGroup(string $group): bool
    {
        return (bool) preg_match('/^[a-z0-9_\-]{1,40}$/', $group);
    }

    protected static function isValidFieldKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $key);
    }

    // ==================================================================
    // App discovery and manifests.
    // ==================================================================

    /**
     * Enumerate all tool_* apps under the plugin directory (including enabled state and group summaries), excluding EXCLUDED_APPS.
     *
     * @return array<int, array<string,mixed>>
     */
    public static function apps(): array
    {
        $root = self::pluginRoot();
        $out = [];
        if (!is_dir($root)) {
            return $out;
        }
        foreach (scandir($root) ?: [] as $dir) {
            if ($dir === '.' || $dir === '..' || !self::isValidApp($dir)) {
                continue;
            }
            if (in_array($dir, self::EXCLUDED_APPS, true)) {
                continue;
            }
            $path = $root . '/' . $dir;
            if (!is_dir($path)) {
                continue;
            }
            $manifest = self::manifest($dir);
            $appCfg = self::readPhpConfig($path . '/config/app.php');
            $label = trim((string) ($manifest['label'] ?? $appCfg['name'] ?? ''));
            if ($label === '') {
                $label = substr($dir, strlen(self::APP_PREFIX));
            }
            $groups = self::groupMetas($dir);
            $out[$dir] = [
                'app' => $dir,
                'label' => $label,
                'description' => (string) ($manifest['description'] ?? $appCfg['description'] ?? ''),
                'version' => (string) ($appCfg['version'] ?? ''),
                'enabled' => self::isEnabled($dir),
                'has_manifest' => is_file($path . '/config/tdk.php'),
                'groups' => $groups,
                'front' => self::frontInfo($dir, $manifest, $groups),
            ];
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Front-end URL information (for the admin TDK center to display / copy / open in a new tab).
     *
     * Only relative paths are returned; the absolute domain is prepended by the front end using the current admin origin
     * (location.origin), avoiding a hard-coded host when the admin is accessed via IP, domain or reverse proxy. The mount
     * prefix shares the same source as route registration (LocalApps::appBase: '' for the main app occupying the root,
     * otherwise the /short-name secondary directory); multi-channel prefixes come from front_prefixes / front_prefix in
     * config/tdk.php, on the same basis as prefixCandidates().
     *
     * @param array<string,mixed>       $manifest
     * @param array<string,string>      $groupMetas
     * @return array{base:string,root:bool,home:string,channels:array<int,array{path:string,label:string,group:string}>}
     */
    protected static function frontInfo(string $app, array $manifest, array $groupMetas = []): array
    {
        $base = self::appBaseSlash($app);
        $home = $base === '' ? '/' : $base . '/';

        $channels = [];
        $seen = [];
        $add = static function (string $prefix, string $label, string $group) use (&$channels, &$seen) {
            $prefix = '/' . trim($prefix, '/');
            $path = $prefix === '/' ? '/' : rtrim($prefix, '/') . '/';
            if (isset($seen[$path])) {
                return;
            }
            $seen[$path] = true;
            $channels[] = ['path' => $path, 'label' => $label, 'group' => $group];
        };

        // The main entry (root or secondary-directory home) is always first; when an app has no pages group it falls back to the first model group (e.g. tool_hanxue's zidian).
        $homeGroup = isset($groupMetas[self::DEFAULT_GROUP])
            ? self::DEFAULT_GROUP
            : ((string) (array_key_first($groupMetas) ?: self::DEFAULT_GROUP));
        $add($home, '前台首页', $homeGroup);

        $raw = $manifest['front_prefixes'] ?? ($manifest['front_prefix'] ?? null);
        if (is_string($raw)) {
            $raw = [$raw];
        }
        if (is_array($raw)) {
            foreach ($raw as $key => $value) {
                if (is_array($value)) {
                    $prefix = (string) ($value['prefix'] ?? '');
                    $group = (string) ($value['group'] ?? self::DEFAULT_GROUP);
                    $label = (string) ($value['webname'] ?? $value['label'] ?? '');
                } else {
                    $isMap = is_string($key) && $key !== '0';
                    $prefix = $isMap ? (string) $key : (string) $value;
                    $group = $isMap ? (string) $value : self::DEFAULT_GROUP;
                    $label = '';
                }
                if ($prefix === '') {
                    continue;
                }
                // Complete the in-app channel prefix with the second-level directory according to the current mount mode (/oil -> /youjia/oil; main-app mode stays /oil).
                $prefix = self::resolveChannelPrefix($prefix, $base);
                if ($label === '') {
                    $label = $groupMetas[$group] ?? $group;
                }
                $add($prefix, $label, $group);
            }
        }

        return [
            'base' => $base,
            'root' => $base === '',
            'home' => $home,
            'channels' => $channels,
        ];
    }

    /**
     * Current mount prefix of the app ('' for the main app, '/short-name' for secondary apps), sharing the same source as the route group($appBase).
     */
    protected static function appBaseSlash(string $app): string
    {
        try {
            $class = 'plugin\\toolcms\\app\\admin\\service\\LocalApps';
            if (class_exists($class) && method_exists($class, 'appBase')) {
                $base = trim((string) $class::appBase($app), '/');
                return $base === '' ? '' : '/' . $base;
            }
        } catch (\Throwable $e) {
            // Fall back to the directory short name when the admin service is unavailable.
        }
        $fallback = self::localAppPrefix($app);
        return $fallback === '/' ? '' : $fallback;
    }

    /**
     * Complete the "in-app channel prefix" declared in config/tdk.php into a full URI prefix:
     * secondary-directory mode /oil + /youjia -> /youjia/oil; main-app mode base='' returns it unchanged;
     * when the mount prefix is already present (/youjia/oil or /youjia) it is idempotent and not concatenated twice.
     */
    protected static function resolveChannelPrefix(string $prefix, string $base): string
    {
        $prefix = '/' . trim($prefix, '/');
        if ($prefix === '/' || $base === '') {
            return $prefix;
        }
        $base = rtrim($base, '/');
        if ($prefix === $base || str_starts_with($prefix, $base . '/')) {
            return $prefix;
        }
        return $base . $prefix;
    }

    /**
     * Whether the app is enabled in toolcms's local app state; treat it as enabled when it cannot be determined (the front end only calls this while the app runs).
     */
    protected static function isEnabled(string $app): bool
    {
        try {
            $class = 'plugin\\toolcms\\app\\admin\\service\\LocalApps';
            if (class_exists($class) && method_exists($class, 'isEnabled')) {
                return (bool) $class::isEnabled($app);
            }
        } catch (\Throwable $e) {
            // Ignore: do not block TDK capability when the core admin service is unavailable.
        }
        return true;
    }

    /**
     * Read the declarations in an app's config/tdk.php (return an empty array when missing or invalid). Read every time to avoid caching the code manifest in the resident process.
     *
     * @return array<string,mixed>
     */
    public static function manifest(string $app): array
    {
        if (!self::isValidApp($app)) {
            return [];
        }
        if (array_key_exists($app, self::$manifestCache)) {
            return self::$manifestCache[$app];
        }
        $file = self::pluginRoot() . '/' . $app . '/config/tdk.php';
        $manifest = is_file($file) ? self::readPhpConfig($file) : [];
        return self::$manifestCache[$app] = $manifest;
    }

    /** @return array<string,mixed> */
    protected static function readPhpConfig(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        try {
            $value = include $file;
            return is_array($value) ? $value : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Group key => group name (used for admin app switching and menus).
     *
     * @return array<string,string>
     */
    public static function groupMetas(string $app): array
    {
        $groups = self::manifestGroups($app);
        $out = [];
        foreach ($groups as $key => $group) {
            $out[$key] = (string) ($group['label'] ?? $key);
        }
        return $out;
    }

    /**
     * All normalized groups (default declarations + fallback pages group).
     *
     * @return array<string,array<string,mixed>>
     */
    protected static function manifestGroups(string $app): array
    {
        $manifest = self::manifest($app);
        $raw = $manifest['groups'] ?? [];
        $out = [];
        if (is_array($raw)) {
            if (array_is_list($raw)) {
                foreach ($raw as $index => $group) {
                    if (!is_array($group)) {
                        continue;
                    }
                    $key = (string) ($group['key'] ?? ('group_' . $index));
                    if (!self::isValidGroup($key)) {
                        continue;
                    }
                    $out[$key] = self::normalizeGroup($group);
                }
            } else {
                foreach ($raw as $key => $group) {
                    $key = (string) $key;
                    if (!self::isValidGroup($key) || !is_array($group)) {
                        continue;
                    }
                    $out[$key] = self::normalizeGroup($group);
                }
            }
        }
        if (!$out) {
            $out[self::DEFAULT_GROUP] = self::normalizeGroup([
                'label' => '页面 TDK',
                'placeholders' => self::commonPlaceholders(),
                'fields' => [],
            ]);
        }
        return $out;
    }

    /** @return array<string,mixed> */
    protected static function normalizeGroup(array $group): array
    {
        $placeholders = [];
        if (is_array($group['placeholders'] ?? null)) {
            foreach ($group['placeholders'] as $token => $desc) {
                $placeholders[(string) $token] = (string) $desc;
            }
        }
        $templates = [];
        if (is_array($group['templates'] ?? null)) {
            foreach ($group['templates'] as $tpl) {
                $templates[] = self::normKey((string) $tpl);
            }
        }
        return [
            'label' => (string) ($group['label'] ?? '页面 TDK'),
            'placeholders' => $placeholders,
            'fields' => self::normalizeFields($group['fields'] ?? []),
            'templates' => array_values(array_unique(array_filter($templates))),
        ];
    }

    /** @return array<string,string> */
    public static function commonPlaceholders(): array
    {
        return [
            '{webname}' => '站点名称（由应用自动传入，也可用 {sitename}）',
            '{title}' => '当前页面主标题（如文章名、城市名、关键词）',
            '{name}' => '当前对象名称（如词条名、品牌名）',
            '{cate_name}' => '栏目 / 分类名称',
            '{page}' => '分页页码',
        ];
    }

    // ==================================================================
    // Rule normalization and custom storage.
    // ==================================================================

    /**
     * Normalize fields (an indexed array or key-value map) into a "key => rule" map and enforce length/structure constraints.
     *
     * @param mixed $fields
     * @return array<string,array{name:string,title:string,keywords:string,description:string}>
     */
    public static function normalizeFields($fields): array
    {
        $out = [];
        if (!is_array($fields)) {
            return $out;
        }
        $index = 1;
        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $name = trim((string) ($field['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $row = [
                'name' => mb_substr($name, 0, 190),
                'title' => self::clip((string) ($field['title'] ?? ''), 200),
                'keywords' => self::clip((string) ($field['keywords'] ?? ''), 500),
                'description' => self::clip((string) ($field['description'] ?? ''), 1000),
            ];
            $fieldKey = (is_int($key) || ctype_digit((string) $key)) ? (string) $index : (string) $key;
            if (!self::isValidFieldKey($fieldKey)) {
                $fieldKey = 'f' . $index;
            }
            $out[$fieldKey] = $row;
            $index++;
        }
        return $out;
    }

    protected static function clip(string $value, int $max): string
    {
        $value = trim($value);
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }

    /**
     * Read all custom rules of an app (read from disk every time, ensuring immediate visibility after writes by multiple workers / external processes).
     *
     * @return array<string,mixed>
     */
    protected static function loadCustom(string $app): array
    {
        if (!self::isValidApp($app)) {
            return ['groups' => []];
        }
        $data = [];
        $file = self::dataFile($app);
        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        if (!isset($data['groups']) || !is_array($data['groups'])) {
            $data['groups'] = [];
        }
        return $data;
    }

    /**
     * Get the currently effective rules for one group of an app (custom overrides first, otherwise manifest defaults).
     *
     * @return array<string,mixed>
     */
    public static function currentGroup(string $app, string $group): array
    {
        $definitions = self::manifestGroups($app);
        $default = $definitions[$group] ?? self::normalizeGroup(['label' => $group]);

        $custom = self::loadCustom($app)['groups'][$group] ?? null;
        $isCustom = is_array($custom) && array_key_exists('fields', $custom);
        $fields = $isCustom ? self::normalizeFields($custom['fields']) : $default['fields'];

        $templates = $default['templates'];
        if (!$templates) {
            $templates = self::scanTemplates($app);
        }

        return [
            'label' => $default['label'],
            'placeholders' => $default['placeholders'],
            'templates' => $templates,
            'default' => $default['fields'],
            'fields' => $fields,
            'custom' => $isCustom,
        ];
    }

    /**
     * One-shot data for the admin page: all apps plus each group's current/default rules and metadata.
     *
     * @return array<string,mixed>
     */
    public static function adminPayload(): array
    {
        $apps = [];
        foreach (self::apps() as $app) {
            $groups = [];
            foreach (self::groupMetas($app['app']) as $groupKey => $label) {
                $current = self::currentGroup($app['app'], $groupKey);
                $groups[$groupKey] = [
                    'label' => $current['label'],
                    'placeholders' => $current['placeholders'],
                    'templates' => $current['templates'],
                    'default' => ['fields' => self::fieldsForJson($current['default'])],
                    'current' => ['fields' => self::fieldsForJson($current['fields'])],
                    'custom' => $current['custom'],
                ];
            }
            $app['groups'] = $groups;
            $apps[] = $app;
        }
        return ['apps' => $apps];
    }

    /**
     * Save one group of rules for an app (the whole group is overwritten).
     *
     * @param mixed $fields
     * @return array{0:bool,1:string}
     */
    public static function saveGroup(string $app, string $group, $fields): array
    {
        if (!self::isValidApp($app) || !self::isValidGroup($group)) {
            return [false, '应用或分组标识不合法'];
        }
        $dir = self::dataDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return [false, '创建数据目录失败：' . $dir];
        }
        $normalized = self::normalizeFields($fields);
        if (!$normalized) {
            // An empty rule is equivalent to disabled: delete this group's custom rules to avoid leaving an empty rule group and a "customized" state.
            self::resetGroup($app, $group);
            return [true, '内容已清空，已恢复成系统默认（不再自定义）'];
        }
        $data = self::loadCustom($app);
        $data['app'] = $app;
        $data['groups'][$group] = [
            'fields' => $normalized,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        $file = self::dataFile($app);
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            return [false, '写入失败，请检查 plugin/toolcms/data/tdk 目录权限'];
        }
        if (!@rename($tmp, $file)) {
            // On Windows rename may fail when overwriting an existing target: delete the target first, then replace (on Linux rename overwrites atomically and this branch is not reached).
            @unlink($file);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
                return [false, '保存失败（临时文件替换出错）'];
            }
        }
        return [true, '已保存，前台马上生效'];
    }

    /**
     * Restore one group of an app to factory defaults (delete that group's custom override; delete the file when it becomes empty).
     *
     * @return array{0:bool,1:string}
     */
    public static function resetGroup(string $app, string $group): array
    {
        if (!self::isValidApp($app) || !self::isValidGroup($group)) {
            return [false, '应用或分组标识不合法'];
        }
        $data = self::loadCustom($app);
        unset($data['groups'][$group]);
        $file = self::dataFile($app);
        if (empty($data['groups'])) {
            @unlink($file);
        } else {
            $json = json_encode(
                $data,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            @file_put_contents($file, $json, LOCK_EX);
        }
        return [true, '已恢复成系统默认内容'];
    }

    // ==================================================================
    // Matching and front-end integration.
    // ==================================================================

    /**
     * Match one TDK rule by candidate identifiers and replace placeholders.
     *
     * @param array<int,string> $keys Candidate page identifiers (template file name, page signature, route segments, etc.), ordered by priority.
     * @param array<string,mixed> $placeholders Placeholder variables.
     * @return array{title:string,keywords:string,description:string}|null
     */
    public static function resolve(
        string $app,
        string $group,
        array $keys,
        array $placeholders = [],
        string $uri = '',
        ?array &$meta = null,
        bool $keepKeyOrder = false
    ): ?array {
        // Source of the matched rule: custom=true means admin-defined (forced override); false means factory default (fills empty values only, preserving the app's dynamic SEO).
        $meta = ['custom' => false];
        if (!self::isValidApp($app) || !self::isValidGroup($group)) {
            return null;
        }
        $current = self::currentGroup($app, $group);
        $meta['custom'] = !empty($current['custom']);
        $fields = $current['fields'];
        if (!$fields) {
            return null;
        }

        // Unified URI: when the integration point does not pass one, take it from the current request; then normalize to a path with a leading slash and query/fragment removed,
        // Keep admin "/URL fragment" rules matching consistently under HTTP and CLI (relative paths).
        if ($uri === '') {
            $uri = self::resolveUri('');
        }
        $uri = '/' . trim((string) (parse_url($uri, PHP_URL_PATH) ?: $uri), '/');

        $keys = array_values(array_unique(array_filter(array_map(
            static fn($key) => self::normKey((string) $key),
            $keys
        ), static fn($key) => $key !== '')));

        // Template-name compatibility: callers may pass a template with a language/module directory prefix (e.g. zh/index, cidian/index);
        // In this case the basename (index) is additionally allowed for generic TDK; full-path rules are more specific and match first during sorting.
        // keepKeyOrder (the old tool_hanxue tdkMatch semantics) matches strictly in the caller's candidate order without basename expansion.
        if (!$keepKeyOrder) {
            $withBasename = $keys;
            foreach ($keys as $key) {
                $base = basename($key);
                if ($base !== '' && $base !== $key) {
                    $withBasename[] = $base;
                }
            }
            $keys = array_values(array_unique($withBasename));
        }

        // {webname} alias fallback: callers often pass sitename / site_name / name.
        $ph = $placeholders;
        if (!isset($ph['webname']) || (string) $ph['webname'] === '') {
            foreach (['sitename', 'site_name', 'webname', 'name'] as $alias) {
                if (isset($ph[$alias]) && (string) $ph[$alias] !== '') {
                    $ph['webname'] = (string) $ph[$alias];
                    break;
                }
            }
        }
        $replace = [];
        foreach ($ph as $token => $value) {
            if (is_scalar($value) || $value === null) {
                $replace['{' . $token . '}'] = (string) $value;
            }
        }

        // 1) Exact match: search among the caller's candidates; for the same rule name only the first hit is used.
        //    When multiple rules match, the more specific identifier wins (more/longer path segments, e.g. zh/home before home),
        //    Prevent generic file-name rules from overriding language/module-prefixed specific rules; when specificity is equal, keep the caller's candidate order.
        $exact = [];
        $used = [];
        $hitOrder = 0;
        foreach ($keys as $key) {
            foreach ($fields as $field) {
                $name = (string) ($field['name'] ?? '');
                if ($name === '' || isset($used[$name])) {
                    continue;
                }
                if (self::normKey($name) === $key) {
                    $used[$name] = true;
                    $exact[] = [
                        'field' => $field,
                        'depth' => substr_count($key, '/'),
                        'len' => strlen($key),
                        'order' => $hitOrder++,
                    ];
                    break;
                }
            }
        }
        if ($keepKeyOrder) {
            // Preserve the original priority of the caller's keys ($exact is collected in the outer traversal order of keys, and order is the candidate order),
            // Replicates the old tool_hanxue tdkMatch semantics: "the first matching candidate template wins".
            usort($exact, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
        } else {
            usort($exact, static function (array $a, array $b): int {
                if ($a['depth'] !== $b['depth']) {
                    return $b['depth'] <=> $a['depth'];
                }
                if ($a['len'] !== $b['len']) {
                    return $b['len'] <=> $a['len'];
                }
                return $a['order'] <=> $b['order'];
            });
        }
        $exactFields = array_map(static fn(array $item) => $item['field'], $exact);

        // 2) Path substring match: name starts with / and appears in the current URI.
        $substr = [];
        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');
            if ($name === '' || isset($used[$name])) {
                continue;
            }
            if (str_starts_with($name, '/') && $uri !== '' && str_contains($uri, $name)) {
                $substr[] = $field;
            }
        }

        foreach (array_merge($exactFields, $substr) as $field) {
            $out = [
                'title' => self::fillPlaceholders((string) ($field['title'] ?? ''), $replace),
                'keywords' => self::fillPlaceholders((string) ($field['keywords'] ?? ''), $replace),
                'description' => self::fillPlaceholders((string) ($field['description'] ?? ''), $replace),
            ];
            // When all title placeholders are missing, only separators may remain (e.g. " - "); treat that as an invalid title,
            // Let the caller keep the original <title>, avoiding overwriting the page title with a string of symbols.
            if (preg_match('/^[\s\-_–—|·,，、:：]+$/u', $out['title'])) {
                $out['title'] = '';
            }
            if ($out['title'] === '' && $out['keywords'] === '' && $out['description'] === '') {
                continue;
            }
            return $out;
        }
        return null;
    }

    /**
     * Replace placeholders; any {token} not provided by the caller is emptied, preventing brace placeholders from leaking to the front-end page.
     *
     * @param array<string,string> $replace
     */
    protected static function fillPlaceholders(string $text, array $replace): string
    {
        $text = strtr($text, $replace);
        return (string) preg_replace('/\{[A-Za-z0-9_]{1,40}\}/', '', $text);
    }

    /**
     * Whether the target SEO field is empty (empty string / whitespace-only / null / unset).
     * Factory default rules only fill gaps, avoiding overwriting dynamic titles, keywords and descriptions generated by each app's renderer.
     */
    protected static function isBlank($value): bool
    {
        return trim((string) ($value ?? '')) === '';
    }

    /**
     * Whether a meta with the given name and a non-empty content already exists in the HTML (tolerant of name/content attribute order and single/double quotes).
     */
    protected static function hasNonEmptyMeta(string $html, string $name): bool
    {
        if (!preg_match_all('/<meta\b[^>]*>/i', $html, $matches)) {
            return false;
        }
        foreach ($matches[0] as $tag) {
            if (!preg_match('/\bname\s*=\s*["\']?' . preg_quote($name, '/') . '["\']?/i', $tag)) {
                continue;
            }
            if (preg_match('/\bcontent\s*=\s*["\'](.*?)["\']/is', $tag, $cm)) {
                $content = trim(html_entity_decode($cm[1], ENT_QUOTES, 'UTF-8'));
                if ($content !== '') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Write into each app's existing $seo array (keys: title / keywords / description); return false and leave it unchanged on no match.
     * Note: the returned value is not escaped; the caller's header output point using htmlspecialchars is responsible for encoding.
     *
     * @param array<string,mixed> $seo
     * @param array<int,string> $keys
     * @param array<string,mixed> $placeholders
     */
    public static function apply(
        array &$seo,
        string $app,
        string $group,
        array $keys,
        array $placeholders = [],
        string $uri = ''
    ): bool {
        self::markHandled($app);
        $meta = ['custom' => false];
        $rule = self::resolve($app, $group, $keys, $placeholders, self::resolveUri($uri), $meta);
        if ($rule === null) {
            return false;
        }
        $force = !empty($meta['custom']);
        foreach (['title', 'keywords', 'description'] as $field) {
            if ($rule[$field] === '') {
                continue;
            }
            // Factory defaults only fill empty values: dynamic SEO already generated by controllers/services is kept unchanged; admin-defined rules force override.
            if (!$force && !self::isBlank($seo[$field] ?? '')) {
                continue;
            }
            $seo[$field] = $rule[$field];
        }
        return true;
    }

    /**
     * Write into each app's view variables (by default mapped to $pageTitle / $pageKeywords / $pageDesc; $map can override).
     *
     * @param array<string,mixed> $vars
     * @param array<string,string> $map TDK field => view variable name.
     * @param array<int,string> $keys
     * @param array<string,mixed> $placeholders
     */
    public static function applyToVars(
        array &$vars,
        string $app,
        string $group,
        array $keys,
        array $placeholders = [],
        array $map = [],
        string $uri = ''
    ): bool {
        $map += [
            'title' => 'pageTitle',
            'keywords' => 'pageKeywords',
            'description' => 'pageDesc',
        ];
        self::markHandled($app);
        $meta = ['custom' => false];
        $rule = self::resolve($app, $group, $keys, $placeholders, self::resolveUri($uri), $meta);
        if ($rule === null) {
            return false;
        }
        $force = !empty($meta['custom']);
        foreach (['title', 'keywords', 'description'] as $field) {
            if ($rule[$field] === '' || !isset($map[$field])) {
                continue;
            }
            $target = $map[$field];
            // Factory defaults only fill empty values: keep dynamic pageTitle/pageKeywords/pageDesc already written by the renderer; admin-defined rules force override.
            if (!$force && !self::isBlank($vars[$target] ?? '')) {
                continue;
            }
            $vars[$target] = $rule[$field];
        }
        return true;
    }

    /**
     * Extract scalars usable as TDK placeholders from each app's render variables (whitelist + one level of common sub-arrays).
     * Only scalars are taken and truncated in length; large arrays/objects are not recursed. The site name webname/sitename is set explicitly by the integrator
     * to avoid inconsistent meanings of same-named site fields across apps. {title} prefers the full original pageTitle, then title.
     *
     * @param array<string,mixed> $vars
     * @return array<string,string>
     */
    public static function placeholdersFromVars(array $vars): array
    {
        $keys = [
            'name', 'title', 'pageTitle', 'pageKeywords', 'pageDesc',
            'keyword', 'keywords', 'kw', 'q', 'query',
            'city', 'cityName', 'city_name', 'province', 'provinceName',
            'country', 'countryName', 'region',
            'date', 'dateint', 'dateymd', 'year', 'month', 'day',
            'term', 'jieqi', 'holiday', 'slug', 'id', 'signame',
            'template', 'tpl', 'category', 'cateName', 'cate_name', 'catName',
            'channel', 'channelName', 'brand', 'product', 'goods', 'price',
            'page', 'p', 'fuel_type', 'cityPinyin', 'city_pinyin',
            'provinceCode', 'cityCode',
        ];
        $sources = [$vars];
        foreach (['seo', 'cfg', 'home', 'data', 'setting', 'site'] as $sub) {
            if (isset($vars[$sub]) && is_array($vars[$sub])) {
                $sources[] = $vars[$sub];
            }
        }

        $out = [];
        foreach ($sources as $source) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $out) || !array_key_exists($key, $source)) {
                    continue;
                }
                $value = $source[$key];
                if (is_bool($value)) {
                    $value = $value ? '1' : '0';
                }
                if (!is_scalar($value)) {
                    continue;
                }
                $value = trim((string) $value);
                if ($value === '') {
                    continue;
                }
                $out[$key] = mb_strlen($value) > 200 ? mb_substr($value, 0, 200) : $value;
            }
        }

        // {title} semantics: prefer the full original SEO title pageTitle (the $vars convention in most apps), then the short title.
        if (isset($out['pageTitle']) && $out['pageTitle'] !== '') {
            $out['title'] = $out['pageTitle'];
        }
        return $out;
    }

    /**
     * String-rendering apps output a head fragment directly (HTML escaping is applied uniformly internally); return an empty string on no match.
     *
     * @param array<int,string> $keys
     * @param array<string,mixed> $placeholders
     */
    public static function headHtml(
        string $app,
        string $group,
        array $keys,
        array $placeholders = [],
        string $uri = ''
    ): string {
        $rule = self::resolve($app, $group, $keys, $placeholders, self::resolveUri($uri));
        if ($rule === null) {
            return '';
        }
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $html = '';
        if ($rule['title'] !== '') {
            $html .= '<title>' . $e($rule['title']) . '</title>' . "\n";
        }
        if ($rule['keywords'] !== '') {
            $html .= '<meta name="keywords" content="' . $e($rule['keywords']) . '">' . "\n";
        }
        if ($rule['description'] !== '') {
            $html .= '<meta name="description" content="' . $e($rule['description']) . '">' . "\n";
        }
        return $html;
    }

    /**
     * Unified exit for string-rendering apps: replace or inject title/meta into the final HTML.
     * It changes content only when a rule matches and the corresponding field is non-empty; on no match it returns the input unchanged, guaranteeing zero regression.
     * This method rewrites HTML directly and applies htmlspecialchars uniformly before output, so callers do not need to escape again.
     *
     * @param array<int,string> $keys
     * @param array<string,mixed> $placeholders
     */
    public static function applyHtml(
        string $html,
        string $app,
        string $group,
        array $keys,
        array $placeholders = [],
        string $uri = '',
        bool $forceFactory = false
    ): string {
        self::markHandled($app);
        // In HTML-rewrite mode, if the caller does not provide the title placeholder, extract it from the original <title>,
        // Let detail/dynamic-page rules use {title} to preserve the dynamic title already generated by the controller.
        if (trim((string) ($placeholders['title'] ?? '')) === ''
            && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $tm)) {
            $placeholders['title'] = html_entity_decode(trim($tm[1]), ENT_QUOTES, 'UTF-8');
        }
        $meta = ['custom' => false];
        $rule = self::resolve($app, $group, $keys, $placeholders, $uri, $meta);
        if ($rule === null || $html === '') {
            return $html;
        }
        // $forceFactory lets exits such as 404 (where the original dynamic SEO need not be kept) force factory rules; admin-defined rules are always forced.
        $force = $forceFactory || !empty($meta['custom']);
        $existingTitle = '';
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $tm0)) {
            $existingTitle = trim(html_entity_decode($tm0[1], ENT_QUOTES, 'UTF-8'));
        }
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $inject = '';

        // Factory default rules only fill empty values: keep an existing non-empty <title> (the app's dynamic title); admin-defined rules force replacement.
        if ($rule['title'] !== '' && ($force || self::isBlank($existingTitle))) {
            $title = $e($rule['title']);
            $titlePattern = '/(<title\b[^>]*>).*?(<\/title>)/is';
            if (preg_match($titlePattern, $html)) {
                $html = preg_replace_callback(
                    $titlePattern,
                    static function ($matches) use ($title) {
                        return $matches[1] . $title . $matches[2];
                    },
                    $html,
                    1
                );
            } else {
                $inject .= '<title>' . $title . '</title>' . "\n";
            }
        }

        foreach (['keywords', 'description'] as $metaName) {
            if ($rule[$metaName] === '') {
                continue;
            }
            // Factory default rules: keep an existing non-empty same-named meta (the app's dynamic SEO); inject only when missing or empty;
            // Admin-defined rules ($force) are removed first then injected, forcing an override.
            if (!$force && self::hasNonEmptyMeta($html, $metaName)) {
                continue;
            }
            $content = $e($rule[$metaName]);
            // Remove same-named meta: clear old values on forced override; when filling defaults, clean up any possibly empty meta (tolerant of attribute order and quotes).
            $html = preg_replace_callback(
                '/<meta\b[^>]*>/i',
                static function ($matches) use ($metaName) {
                    return preg_match(
                        '/\bname\s*=\s*["\']?' . preg_quote($metaName, '/') . '["\']?/i',
                        $matches[0]
                    ) ? '' : $matches[0];
                },
                $html
            );
            $inject .= '<meta name="' . $metaName . '" content="' . $content . '">' . "\n";
        }

        if ($inject !== '') {
            if (preg_match('/<\/head>/i', $html)) {
                $html = preg_replace('/<\/head>/i', $inject . '</head>', $html, 1);
            } elseif (preg_match('/<head\b[^>]*>/i', $html, $headMatches, PREG_OFFSET_CAPTURE)) {
                $pos = $headMatches[0][1] + strlen($headMatches[0][0]);
                $html = substr($html, 0, $pos) . "\n" . $inject . substr($html, $pos);
            } else {
                $html = $inject . $html;
            }
        }
        return $html;
    }

    // ==================================================================
    // Unified 404 exit: app index/404 rule / central generic 404 TDK / noindex.
    // Explicit-route 404s are handled by TdkAutoMiddleware; the root-mode Route::fallback 404
    // (Without the '@' middleware) called by $filteredRun in plugin/toolcms/config/route.php; both entry points share the same basis.
    // ==================================================================

    /**
     * App site name: prefer the top-level webname in config/tdk.php, falling back to the app manifest label.
     */
    public static function appWebname(string $app): string
    {
        if (!self::isValidApp($app)) {
            return '';
        }
        $manifest = self::manifest($app);
        if (isset($manifest['webname']) && is_string($manifest['webname']) && trim($manifest['webname']) !== '') {
            return trim($manifest['webname']);
        }
        foreach (self::apps() as $info) {
            if (($info['app'] ?? '') === $app) {
                return (string) ($info['label'] ?? $app);
            }
        }
        return $app;
    }

    /**
     * Find index/404 and 404 rules across all groups of an app (prefer the caller-specified group, then group metadata order).
     *
     * @param array<string,string> $placeholders
     * @return array{group:string,rule:array<string,string>,custom:bool}|null
     */
    protected static function findNotFoundRule(string $app, string $preferGroup, array $placeholders, string $uri): ?array
    {
        if (!self::isValidApp($app)) {
            return null;
        }
        $groups = self::groupMetas($app);
        $ordered = [];
        if ($preferGroup !== '' && isset($groups[$preferGroup])) {
            $ordered[] = $preferGroup;
        }
        foreach (array_keys($groups) as $group) {
            if (!in_array($group, $ordered, true)) {
                $ordered[] = $group;
            }
        }
        if (!$ordered) {
            $ordered[] = self::DEFAULT_GROUP;
        }
        foreach ($ordered as $group) {
            $meta = ['custom' => false];
            $rule = self::resolve($app, $group, ['index/404', '404'], $placeholders, $uri, $meta);
            if ($rule !== null) {
                return ['group' => $group, 'rule' => $rule, 'custom' => !empty($meta['custom'])];
            }
        }
        return null;
    }

    /**
     * Central generic 404 TDK used when an app has no 404 rule: force-replaces title/keywords/description.
     */
    protected static function applyGenericNotFound(string $html, string $webname): string
    {
        $webname = trim($webname) !== '' ? $webname : '本站';
        $title = '页面不存在_404 - ' . $webname;
        $keywords = '404,页面不存在,' . $webname;
        $description = '您访问的页面不存在或已被移动，请返回' . $webname . '首页继续浏览。';
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        $titlePattern = '/(<title\b[^>]*>).*?(<\/title>)/is';
        if (preg_match($titlePattern, $html)) {
            $html = preg_replace_callback(
                $titlePattern,
                static fn(array $m): string => $m[1] . $e($title) . $m[2],
                $html,
                1
            );
        }

        $inject = '';
        foreach (['keywords' => $keywords, 'description' => $description] as $metaName => $metaValue) {
            // Forced override: first remove same-named meta (tolerant of attribute order/quotes), then inject uniformly before </head>.
            $html = preg_replace_callback(
                '/<meta\b[^>]*>/i',
                static function (array $m) use ($metaName): string {
                    return preg_match(
                        '/\bname\s*=\s*["\']?' . preg_quote($metaName, '/') . '["\']?/i',
                        $m[0]
                    ) ? '' : $m[0];
                },
                $html
            );
            $inject .= '<meta name="' . $metaName . '" content="' . $e($metaValue) . '">' . "\n";
        }
        if (!preg_match($titlePattern, $html)) {
            $inject = '<title>' . $e($title) . '</title>' . "\n" . $inject;
        }

        if ($inject !== '') {
            if (preg_match('/<\/head>/i', $html)) {
                $html = preg_replace('/<\/head>/i', $inject . '</head>', $html, 1);
            } elseif (preg_match('/<head\b[^>]*>/i', $html, $headMatches, PREG_OFFSET_CAPTURE)) {
                $pos = $headMatches[0][1] + strlen($headMatches[0][0]);
                $html = substr($html, 0, $pos) . "\n" . $inject . substr($html, $pos);
            } else {
                $html = $inject . $html;
            }
        }
        return $html;
    }

    /**
     * Idempotently inject/merge robots noindex: when a robots meta already exists, remove conflicting index directives and add noindex;
     * when none exists, insert before </head>; repeated calls never produce duplicate tags.
     */
    public static function injectNoIndex(string $html): string
    {
        $pattern = '#<meta\b[^>]*\bname\s*=\s*["\']?robots["\']?[^>]*>#i';
        $count = 0;
        $html = preg_replace_callback($pattern, static function (array $m) use (&$count): string {
            $count++;
            $tag = $m[0];
            if (!preg_match('#\bcontent\s*=\s*["\'](.*?)["\']#is', $tag, $cm)) {
                return preg_replace('#\s*/?>\s*$#', ' content="noindex">', $tag, 1);
            }
            $content = html_entity_decode($cm[1], ENT_QUOTES, 'UTF-8');
            $tokens = preg_split('/[,，\s]+/', strtolower(trim($content)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $tokens = array_values(array_diff($tokens, ['index']));
            array_unshift($tokens, 'noindex');
            $tokens = array_values(array_unique($tokens));
            $newContent = htmlspecialchars(implode(',', $tokens), ENT_QUOTES, 'UTF-8');
            return preg_replace_callback(
                '#(\bcontent\s*=\s*["\'])(.*?)(["\'])#is',
                static fn(array $x): string => $x[1] . $newContent . $x[3],
                $tag,
                1
            );
        }, $html);

        if ($count > 0) {
            return $html;
        }
        $tag = '<meta name="robots" content="noindex">';
        if (preg_match('/<\/head>/i', $html)) {
            return preg_replace('/<\/head>/i', $tag . "\n</head>", $html, 1);
        }
        if (preg_match('/<head\b[^>]*>/i', $html, $headMatches, PREG_OFFSET_CAPTURE)) {
            $pos = $headMatches[0][1] + strlen($headMatches[0][0]);
            return substr($html, 0, $pos) . "\n" . $tag . substr($html, $pos);
        }
        return $tag . $html;
    }

    /**
     * Unified rewriting of 404 HTML: prefer the app's index/404 rule (across groups, forced), otherwise the central generic 404 TDK;
     * finally add noindex idempotently. Non-HTML / missing </head> is returned unchanged.
     *
     * @param array<string,string> $placeholders
     */
    public static function notFoundHtml(
        string $html,
        string $app,
        string $preferGroup = '',
        array $placeholders = [],
        string $uri = ''
    ): string {
        if ($html === '' || stripos($html, '</head>') === false) {
            return $html;
        }
        // 404 is an app-level error page: {webname} always uses the app-level site name, avoiding a channel name inferred from the channel prefix.
        // (e.g. /youjia/oil corresponds to "international crude oil") polluting the 404 title; fall back to the passed value / URI-inferred site name only when the app is missing.
        $webname = '';
        if ($app !== '' && self::isValidApp($app)) {
            $webname = self::appWebname($app);
        }
        if ($webname === '') {
            $webname = trim((string) ($placeholders['webname'] ?? ''));
        }
        if ($webname === '') {
            // When the root app is missing (site-group/plain-text fallback), use only the site name inferred from the URI prefix for generic copy.
            $guess = self::matchAppByUri($uri);
            $webname = (string) ($guess['webname'] ?? '本站');
        }
        if ($webname === '') {
            $webname = '本站';
        }
        $placeholders['webname'] = $webname;

        if ($app !== '' && self::isValidApp($app)) {
            self::markHandled($app);
            $found = self::findNotFoundRule($app, $preferGroup, $placeholders, $uri);
            if ($found !== null) {
                $html = self::applyHtml(
                    $html,
                    $app,
                    $found['group'],
                    ['index/404', '404'],
                    $placeholders,
                    $uri,
                    true
                );
            } else {
                $html = self::applyGenericNotFound($html, $webname);
            }
        } else {
            $html = self::applyGenericNotFound($html, $webname);
        }
        return self::injectNoIndex($html);
    }

    /**
     * 404 exit for root-mode Route::fallback (without the '@' middleware): only handle 404 HTML responses;
     * other statuses/types are returned unchanged. The fallback 404 body is rendered by the root app, so TDK belongs to rootApp,
     * not to the secondary app inferred from the URL prefix, avoiding a mismatch of "secondary-app title + root-app 404 body".
     */
    public static function applyNotFoundResponse(
        \support\Request $request,
        \Webman\Http\Response $response
    ): \Webman\Http\Response {
        try {
            if ($response->getStatusCode() !== 404) {
                return $response;
            }
            $type = $response->getHeader('Content-Type');
            if (is_array($type)) {
                $type = (string) ($type[0] ?? '');
            }
            $type = trim((string) $type);
            if ($type !== '' && stripos($type, 'text/html') === false) {
                return $response;
            }
            $html = (string) $response->rawBody();
            if ($html === '' || stripos($html, '</head>') === false) {
                return $response;
            }

            $path = '/' . ltrim((string) $request->path(), '/');
            $rootApp = '';
            try {
                $class = 'plugin\\toolcms\\app\\admin\\service\\LocalApps';
                if (class_exists($class) && method_exists($class, 'rootApp')) {
                    $rootApp = (string) $class::rootApp();
                }
            } catch (\Throwable $e) {
                $rootApp = '';
            }

            $webname = $rootApp !== '' ? self::appWebname($rootApp) : '';
            $newHtml = self::notFoundHtml(
                $html,
                $rootApp,
                '',
                ['webname' => $webname],
                $path
            );
            if ($newHtml !== $html) {
                $response = $response->withBody($newHtml);
            }
        } catch (\Throwable $e) {
            \support\Log::error(
                'SeoTdk applyNotFoundResponse failed: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine()
            );
        }
        return $response;
    }

    // ==================================================================
    // Request-level integration marker (used by the global fallback middleware to decide whether a fallback is needed).
    // ==================================================================

    public static function markHandled(string $app): void
    {
        if (self::isValidApp($app)) {
            self::$handledApps[$app] = true;
        }
    }

    public static function isHandled(string $app): bool
    {
        return isset(self::$handledApps[$app]);
    }

    public static function resetHandled(): void
    {
        self::$handledApps = [];
    }

    /**
     * For admin/JSON output: empty rules must be encoded as {} (object) rather than [] (array),
     * so the front end does not mistake an empty object for a list.
     *
     * @param array<string,mixed> $fields
     * @return array<string,mixed>|object
     */
    public static function fieldsForJson(array $fields)
    {
        return $fields ? $fields : new \stdClass();
    }

    // ==================================================================
    // URI -> app/group inference (shared by the global fallback middleware and admin prefix hints).
    // ==================================================================

    /**
     * Built-in front-end mount prefixes (the same routing locally and online; shengxiao/wannianli use special prefixes).
     * Each app's config/tdk.php front_prefixes can extend/override them; new apps without declarations fall back to the
     * short-name derivation in LocalApps::appPrefix().
     *
     * Note: /zidian, /cidian, /chengyu etc. are channel prefixes of tool_hanxue (Chinese literature; guoxue is its front-end
     * theme, NOT a standalone tool_guoxue app); they are declared per model group via front_prefixes in
     * tool_hanxue/config/tdk.php and are no longer attached to the historical name tool_guoxue.
     *
     * @var array<string,array{0:string,1:string,2:string}> prefix (without trailing slash) => [app,group,webname]
     */
    protected static array $builtinPrefixes = [
        '/age' => ['tool_age', 'pages', '年龄一点通'],
        '/fcanfa' => ['tool_fcanfa', 'pages', '英美金服'],
        '/jinjia' => ['tool_jinjia', 'pages', '今日金价'],
        '/nav' => ['tool_nav', 'pages', 'NaviAI'],
        '/shengxiao' => ['tool_shengxiao', 'pages', '农历生肖网'],
        '/time' => ['tool_time', 'pages', '十二时辰网'],
        '/wnl' => ['tool_wannianli', 'pages', '万年历日历查询'],
        '/weather' => ['tool_weather', 'pages', '天气视窗'],
        '/youjia' => ['tool_youjia', 'pages', '今日油价'],
    ];

    /**
     * Infer the owning tool_* app and group from the current URI (longest prefix first, matched on path-segment boundaries).
     *
     * @return array{app:string,group:string,webname:string,prefix:string}|null
     */
    public static function matchAppByUri(string $uri): ?array
    {
        $path = '/' . trim((string) parse_url($uri, PHP_URL_PATH) ?: '', '/');
        if ($path === '/') {
            return null;
        }
        $candidates = self::prefixCandidates();
        uasort($candidates, static fn($a, $b) => strlen($b['prefix']) <=> strlen($a['prefix']));
        foreach ($candidates as $c) {
            $base = rtrim($c['prefix'], '/');
            if ($path === $base || str_starts_with($path, $base . '/')) {
                return $c;
            }
        }
        return null;
    }

    /**
     * @return array<int,array{app:string,group:string,webname:string,prefix:string}>
     */
    protected static function prefixCandidates(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $map = [];
        foreach (self::$builtinPrefixes as $prefix => [$app, $group, $webname]) {
            if (in_array($app, self::EXCLUDED_APPS, true)) {
                continue;
            }
            $map[] = ['prefix' => $prefix, 'app' => $app, 'group' => $group, 'webname' => $webname];
        }
        foreach (self::apps() as $appInfo) {
            $app = $appInfo['app'];
            $appBase = self::appBaseSlash($app);
            $manifest = self::manifest($app);
            $webname = (string) ($manifest['webname'] ?? $appInfo['label'] ?? $app);
            $prefixes = $manifest['front_prefixes'] ?? ($manifest['front_prefix'] ?? null);
            $declared = is_array($prefixes) || is_string($prefixes);
            if (is_string($prefixes)) {
                $prefixes = [$prefixes];
            }
            if (is_array($prefixes)) {
                foreach ($prefixes as $key => $value) {
                    if (is_array($value)) {
                        $prefix = (string) ($value['prefix'] ?? '');
                        $group = (string) ($value['group'] ?? self::DEFAULT_GROUP);
                        $name = (string) ($value['webname'] ?? $webname);
                    } else {
                        $isMap = is_string($key) && $key !== '0';
                        $prefix = $isMap ? (string) $key : (string) $value;
                        $group = $isMap ? (string) $value : self::DEFAULT_GROUP;
                        $name = $webname;
                    }
                    $prefix = '/' . trim($prefix, '/');
                    // Same basis as frontInfo(): complete the in-app channel prefix with the second-level directory by mount mode, for URI-prefix inference.
                    $prefix = self::resolveChannelPrefix($prefix, $appBase);
                    if ($prefix !== '/' && self::isValidGroup($group)) {
                        $map[] = ['prefix' => $prefix, 'app' => $app, 'group' => $group, 'webname' => $name];
                    }
                }
            }
            // For new apps without a declared prefix, fall back to the short name derived by LocalApps (recognizable with zero configuration).
            if (!$declared) {
                $base = self::localAppPrefix($app);
                if ($base !== '' && $base !== '/') {
                    $map[] = ['prefix' => $base, 'app' => $app, 'group' => self::DEFAULT_GROUP, 'webname' => $webname];
                }
            }
        }
        $seen = [];
        $unique = [];
        foreach ($map as $c) {
            $k = $c['prefix'] . '|' . $c['app'] . '|' . $c['group'];
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $unique[] = $c;
        }
        return $cache = $unique;
    }

    protected static function localAppPrefix(string $app): string
    {
        try {
            $class = 'plugin\\toolcms\\app\\admin\\service\\LocalApps';
            if (class_exists($class) && method_exists($class, 'appPrefix')) {
                $prefix = (string) $class::appPrefix($app);
                return $prefix === '' ? '' : '/' . trim($prefix, '/');
            }
        } catch (\Throwable $e) {
            // Ignore: fall back to the directory prefix when the admin service is unavailable.
        }
        return '/' . substr($app, strlen(self::APP_PREFIX));
    }

    protected static function resolveUri(string $uri): string
    {
        if ($uri !== '') {
            return $uri;
        }
        try {
            if (function_exists('request')) {
                $request = request();
                if ($request) {
                    return (string) $request->uri();
                }
            }
        } catch (\Throwable $e) {
            // Ignore under CLI or when there is no request context.
        }
        return '';
    }

    /**
     * Normalize a template file name: strip the extension (.html/.htm/.php), unify slashes and trim leading/trailing slashes.
     */
    public static function normKey(string $value): string
    {
        $value = trim(str_replace('\\', '/', $value));
        $value = (string) preg_replace('/\.(html?|htm|php)$/i', '', $value);
        return trim($value, '/');
    }

    // ==================================================================
    // Template file-name scanning (admin matching-candidate hints only; does not affect matching correctness).
    // ==================================================================

    /**
     * Scan an app's view template file names: PHP views under app/view (preserving language/subdirectories) plus htm under app/theme/*.
     *
     * @return array<int,string>
     */
    public static function scanTemplates(string $app): array
    {
        if (!self::isValidApp($app)) {
            return [];
        }
        if (array_key_exists($app, self::$templatesCache)) {
            return self::$templatesCache[$app];
        }
        $base = self::pluginRoot() . '/' . $app;
        $names = [];

        // Register one front-end template file: provide both the relative path (e.g. pages/home, zh/home, zidian/entry) and the file name (home).
        $addFile = static function (string $file, string $rootDir) use (&$names): void {
            if (!is_file($file)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($file, strlen($rootDir) + 1));
            if ($relative === '' || str_starts_with($relative, 'admin/') || str_contains($relative, '/admin/')) {
                return; // Front-end templates only; exclude admin views.
            }
            $names[] = self::normKey($relative);
            $names[] = self::normKey(basename($file));
        };

        $scanDir = static function (string $dir, array $exts) use ($addFile): void {
            if (!is_dir($dir)) {
                return;
            }
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if (!$file->isFile() || !in_array(strtolower($file->getExtension()), $exts, true)) {
                        continue;
                    }
                    $addFile($file->getPathname(), $dir);
                }
            } catch (\Throwable $e) {
                // Ignore when the directory is not readable.
            }
        };

        // 1) app/view (fcanfa / shengxiao / wannianli, etc.)
        $scanDir($base . '/app/view', ['php']);
        // 2) Plugin-root templates (time / age / guoxue, including {lang}/{module} subdirectories).
        $scanDir($base . '/template', ['php', 'htm', 'html']);
        // 3) Plugin root views (nav / youjia / weather, etc.)
        $scanDir($base . '/view', ['php', 'htm', 'html']);

        // 4) app/theme/*/*.htm (hanxue style, kept for compatibility).
        $themeDir = $base . '/app/theme';
        if (is_dir($themeDir)) {
            foreach (glob($themeDir . '/*/*.htm') ?: [] as $file) {
                $names[] = self::normKey(basename($file));
            }
        }

        $names = array_values(array_unique(array_filter($names, static fn($n) => $n !== '')));
        sort($names);
        $names = array_slice($names, 0, 400);
        return self::$templatesCache[$app] = $names;
    }
}
