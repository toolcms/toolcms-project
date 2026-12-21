<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\service\Hook;
use plugin\toolcms\app\service\PluginLoader;
use support\Db;
use support\Log;
use Throwable;
use ZipArchive;

/**
 * TOOLCMS 插件管理服务
 *
 * 负责插件生命周期：启用 / 停用 / 卸载 / 删除 / 上传 / 设置。
 *
 * 插件只对 TOOLCMS 生效：
 *   - 不进 config/plugin，不会被 Webman 当全局插件加载
 *   - 固定页面在 config/admin_menu.php
 *   - 已启用插件的后台页面和设置页统一由 settingsMenu() 挂到一级「插件配置」
 *   - 插件市场这类系统入口仍留在「扩展管理」
 *   - 钩子只由 TOOLCMS 前台/后台的固定触发点调用
 */
class PluginService
{
    /**
     * 插件列表（插件管理页用）
     * @return array<string, array>
     */
    public static function plugins(): array
    {
        $state = PluginLoader::state();
        $errors = Hook::bootErrors();
        $hookCounts = Hook::pluginHookCounts();
        $list = [];
        foreach (PluginLoader::manifests() as $name => $manifest) {
            $entry = (array)($state['state'][$name] ?? []);
            $dir = PluginLoader::pluginPath($name);
            $list[$name] = [
                'name' => $name,
                'title' => (string)$manifest['title'],
                'description' => (string)$manifest['description'],
                'icon' => (string)($manifest['icon'] ?? 'layui-icon-app'),
                'author' => (string)$manifest['author'],
                'version' => (string)$manifest['version'],
                'enabled' => !empty($entry['enabled']),
                'installed' => !empty($entry['installed']),
                'installed_at' => (string)($entry['installed_at'] ?? ''),
                'hook_count' => (int)($hookCounts[$name] ?? 0),
                'menu_count' => count((array)$manifest['admin']) + (!empty($manifest['settings']) ? 1 : 0),
                'setting_count' => count((array)$manifest['settings']),
                'has_settings_page' => self::hasSettingsPage($name, $manifest),
                'has_page' => self::firstView($manifest) !== '',
                'has_sql' => is_file($dir . '/' . ($manifest['install_sql'] ?: 'install.sql')),
                'has_routes' => is_file($dir . '/' . ($manifest['routes'] ?: 'routes.php')),
                'page_url' => self::pageUrl($name, self::firstView($manifest)),
                'error' => $errors[$name] ?? '',
                'is_builtin' => !empty($manifest['builtin']),
            ];
        }
        return $list;
    }

    /**
     * 启用（未安装时先安装）
     * @param string $name
     * @return array [bool $ok, string $msg]
     */
    public static function enable(string $name): array
    {
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return [false, '插件目录或 plugin.php 不存在'];
        }

        $state = PluginLoader::state();
        $entry = (array)($state['state'][$name] ?? []);
        if (empty($entry['installed'])) {
            [$ok, $msg] = self::runInstall($name, $manifest, $entry);
            if (!$ok) {
                return [false, $msg];
            }
            $state = PluginLoader::state();
            $entry = (array)($state['state'][$name] ?? []);
        }

        // 安装后仍被标记为未安装，说明安装脚本没跑通，不能继续启用
        if (empty($entry['installed'])) {
            return [false, '插件安装未完成，无法启用'];
        }

        // 编辑器插件互斥：同一时间只允许启用一个，启用新的会自动停用旧的
        $isEditor = (string)($manifest['type'] ?? '') === 'editor';
        $disabledEditors = [];
        if ($isEditor) {
            foreach (PluginLoader::manifests() as $otherName => $otherManifest) {
                if ($otherName === $name || (string)($otherManifest['type'] ?? '') !== 'editor') {
                    continue;
                }
                if (!PluginLoader::isEnabled($otherName)) {
                    continue;
                }
                $state['state'][$otherName] = array_merge((array)($state['state'][$otherName] ?? []), [
                    'enabled' => false,
                ]);
                $disabledEditors[$otherName] = $otherManifest;
            }
        }

        $state['state'][$name] = array_merge($entry, [
            'enabled' => true,
            'version' => (string)$manifest['version'],
        ]);
        if (!PluginLoader::saveState($state)) {
            return [false, '写入 config/plugins.json 失败，请检查 plugin/toolcms/config 目录权限'];
        }

        // 编辑器插件切换后，把新启用的编辑器设为默认内容编辑器
        if ($isEditor) {
            EditorManager::setActive($name);
            // 启用即把静态资源发布到 public，浏览器直接读文件，不依赖路由是否重载
            try {
                EditorManager::publishAssets($name, true);
            } catch (Throwable $e) {
                Log::warning('toolcms editor asset publish failed on enable [' . $name . ']: ' . $e->getMessage());
            }
        }

        // 旧编辑器已经写入禁用状态，再执行停用生命周期
        foreach ($disabledEditors as $otherName => $otherManifest) {
            self::callLifecycle($otherManifest, 'disable', $otherName);
            try {
                EditorManager::removeAssets($otherName);
            } catch (Throwable $e) {
                Log::warning('toolcms editor asset cleanup failed on switch [' . $otherName . ']: ' . $e->getMessage());
            }
        }

        // 本进程立即重载钩子；其它进程触发钩子时按 mtime 自动重载
        Hook::reset();
        self::callLifecycle($manifest, 'enable', $name);

        $routesFile = PluginLoader::pluginPath($name) . '/' . (((string)($manifest['routes'] ?? '')) ?: 'routes.php');
        $note = is_file($routesFile) ? '；该插件带前台路由，需重载 webman（重启站点）后新路由才可用' : '';
        $autoDisabled = $disabledEditors
            ? '；已自动停用：' . implode('、', array_map(static fn($item) => (string)($item['title'] ?? ''), $disabledEditors))
            : '';
        return [true, '已启用「' . $manifest['title'] . '」' . $note . $autoDisabled];
    }

    /**
     * 停用：撤菜单、关钩子，数据与设置保留
     * @param string $name
     * @return array [bool $ok, string $msg]
     */
    public static function disable(string $name): array
    {
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return [false, '插件目录或 plugin.php 不存在'];
        }
        if (!PluginLoader::isEnabled($name)) {
            return [false, '该插件当前没有启用'];
        }

        self::callLifecycle($manifest, 'disable', $name);

        $state = PluginLoader::state();
        if (!isset($state['state'][$name])) {
            $state['state'][$name] = ['installed' => true];
        }
        $state['state'][$name]['enabled'] = false;
        if (!PluginLoader::saveState($state)) {
            return [false, '写入 config/plugins.json 失败，请检查 plugin/toolcms/config 目录权限'];
        }

        // 状态写成功后再删公开资源；写失败时保留资源，避免出现“仍启用但没有资源”的半状态
        if ((string)($manifest['type'] ?? '') === 'editor') {
            try {
                EditorManager::removeAssets($name);
            } catch (Throwable $e) {
                Log::warning('toolcms editor asset cleanup failed on disable [' . $name . ']: ' . $e->getMessage());
            }
        }

        Hook::reset();
        return [true, '已停用「' . $manifest['title'] . '」，数据与设置已保留，重新启用即可恢复'];
    }

    /**
     * 卸载：停用 + 执行卸载脚本（清数据表/设置），目录保留
     * @param string $name
     * @return array [bool $ok, string $msg]
     */
    public static function uninstall(string $name): array
    {
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return [false, '插件目录或 plugin.php 不存在'];
        }
        if (!PluginLoader::isInstalled($name)) {
            return [false, '该插件还没有安装'];
        }

        if (PluginLoader::isEnabled($name)) {
            self::disable($name);
        }

        self::callLifecycle($manifest, 'uninstall', $name);

        $errors = self::runUninstallSql($name, $manifest);

        // 卸载要真的删条目：走 forget()，不要 unset 后整体覆盖状态文件
        PluginLoader::forget($name);

        // 状态清理后再删公开资源；无论是启用状态还是残留文件都清掉
        if ((string)($manifest['type'] ?? '') === 'editor') {
            try {
                EditorManager::removeAssets($name);
            } catch (Throwable $e) {
                Log::warning('toolcms editor asset cleanup failed on uninstall [' . $name . ']: ' . $e->getMessage());
            }
        }
        Hook::reset();

        if ($errors) {
            return [false, '已停用插件，但卸载 SQL 有 ' . count($errors) . ' 条执行失败：'
                . implode('；', array_slice($errors, 0, 3))];
        }
        return [true, '已卸载「' . $manifest['title'] . '」，数据表与设置已清理，插件目录保留，可再次启用'];
    }

    /**
     * 删除：先卸载，再把目录移入 plugins/.trash
     * @param string $name
     * @return array [bool $ok, string $msg]
     */
    public static function remove(string $name): array
    {
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return [false, '插件目录或 plugin.php 不存在'];
        }
        if (!empty($manifest['builtin'])) {
            return [false, '「' . $manifest['title'] . '」是 TOOLCMS 内置插件，不能删除'];
        }

        if (PluginLoader::isInstalled($name)) {
            self::uninstall($name);
        }

        $trash = PluginLoader::pluginsPath() . '/.trash';
        if (!is_dir($trash) && !@mkdir($trash, 0755, true) && !is_dir($trash)) {
            return [false, '无法创建回收目录 plugins/.trash，请检查目录权限'];
        }
        $dest = $trash . '/' . $name . '-' . date('Ymd-His');
        if (!@rename(PluginLoader::pluginPath($name), $dest)) {
            return [false, '移入回收站失败，请检查 plugin/toolcms/plugins 目录权限'];
        }
        if ((string)($manifest['type'] ?? '') === 'editor') {
            try {
                EditorManager::removeAssets($name);
            } catch (Throwable $e) {
                Log::warning('toolcms editor asset cleanup failed on remove [' . $name . ']: ' . $e->getMessage());
            }
        }

        // 卸载要真的删条目：走 forget()，不要 unset 后整体覆盖状态文件
        PluginLoader::forget($name);
        PluginLoader::flush();
        Hook::reset();

        return [true, '已移到 plugins/.trash/' . basename($dest) . '，需要恢复时把它移回 plugins/ 并改回原名'];
    }

    /**
     * 保存插件设置（只接受清单里声明过的字段）
     * @param string $name
     * @param array $input
     * @return array [bool $ok, string $msg]
     */
    public static function saveSettings(string $name, array $input): array
    {
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null) {
            return [false, '插件不存在'];
        }
        if (empty($manifest['settings'])) {
            return [false, '该插件没有可配置项'];
        }

        $values = PluginLoader::settings($name);
        foreach ((array)$manifest['settings'] as $field) {
            $key = (string)($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $type = (string)($field['type'] ?? 'text');
            if ($type === 'switch') {
                $values[$key] = !empty($input[$key]) ? '1' : '0';
                continue;
            }
            if (!array_key_exists($key, $input)) {
                // 复选框/栏目多选类字段未提交视为空值，文本框/下拉框保持原值
                if (in_array($type, ['checkbox', 'categories'], true)) {
                    $values[$key] = '';
                }
                continue;
            }
            $value = $input[$key];
            if (is_array($value)) {
                $value = implode(',', array_map(static fn($v) => trim((string)$v), $value));
            }
            $value = trim((string)$value);
            if ($type === 'number' && $value !== '' && !is_numeric($value)) {
                return [false, '「' . ($field['title'] ?? $key) . '」只能填数字'];
            }
            $values[$key] = $value;
        }

        if (!PluginLoader::saveSettings($name, $values)) {
            return [false, '写入 config/plugins.json 失败，请检查 plugin/toolcms/config 目录权限'];
        }
        return [true, '设置已保存'];
    }

    /**
     * 上传 zip 插件包
     * @param array $file $_FILES 里的单项
     * @return array [bool $ok, string $msg, string $name]
     */
    public static function upload(array $file): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? 1) !== 0) {
            return [false, '没有收到上传文件，或上传失败', ''];
        }
        if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'zip') {
            return [false, '只支持 .zip 插件包', ''];
        }
        $size = (int)($file['size'] ?? 0);
        if ($size > 30 * 1024 * 1024) {
            return [false, '插件包不能超过 30MB', ''];
        }

        $zip = new ZipArchive();
        if ($zip->open((string)$file['tmp_name']) !== true) {
            return [false, '无法读取 zip 包', ''];
        }
        // 防目录穿越：带 ../ 或绝对路径的包直接拒绝
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string)$zip->getNameIndex($i);
            if ($entry === '') {
                continue;
            }
            if (str_contains($entry, '../') || str_starts_with($entry, '/') || str_contains($entry, '\\')) {
                $zip->close();
                return [false, '插件包里有非法路径：' . $entry, ''];
            }
        }

        $root = PluginLoader::pluginsPath();
        if (!is_dir($root) && !@mkdir($root, 0755, true) && !is_dir($root)) {
            $zip->close();
            return [false, '无法创建 plugin/toolcms/plugins 目录', ''];
        }
        $tmpDir = rtrim($root, '/') . '/.upload-' . bin2hex(random_bytes(4));
        if (!@mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
            $zip->close();
            return [false, '无法创建临时目录，请检查目录权限', ''];
        }
        $zip->extractTo($tmpDir);
        $zip->close();

        // 允许包内多套一层目录
        $manifestFile = $tmpDir . '/plugin.php';
        $pluginDir = $tmpDir;
        if (!is_file($manifestFile)) {
            foreach ((array)glob($tmpDir . '/*', GLOB_ONLYDIR) as $dir) {
                if (is_file($dir . '/plugin.php')) {
                    $manifestFile = $dir . '/plugin.php';
                    $pluginDir = $dir;
                    break;
                }
            }
        }
        if (!is_file($manifestFile)) {
            self::deleteDir($tmpDir);
            return [false, '插件包里没有 plugin.php，不是有效的 TOOLCMS 插件', ''];
        }

        try {
            $manifest = include $manifestFile;
        } catch (Throwable $e) {
            self::deleteDir($tmpDir);
            return [false, 'plugin.php 解析失败：' . $e->getMessage(), ''];
        }
        if (!is_array($manifest) || empty($manifest['name'])) {
            self::deleteDir($tmpDir);
            return [false, 'plugin.php 必须 return 一个带 name 的数组', ''];
        }
        $name = (string)$manifest['name'];
        if (!PluginLoader::isValidName($name)) {
            self::deleteDir($tmpDir);
            return [false, '插件名只能用小写字母、数字、下划线，2-30 位，且以字母开头', ''];
        }
        if (is_dir(PluginLoader::pluginPath($name))) {
            self::deleteDir($tmpDir);
            return [false, '插件「' . $name . '」已存在，请先删除旧目录或改名后再上传', ''];
        }
        if (!@rename($pluginDir, PluginLoader::pluginPath($name))) {
            // rename 跨盘失败时退化为复制
            if (!self::copyDir($pluginDir, PluginLoader::pluginPath($name))) {
                self::deleteDir($tmpDir);
                return [false, '写入插件目录失败，请检查 plugin/toolcms/plugins 权限', ''];
            }
        }
        self::deleteDir($tmpDir);

        // 清单缓存失效，让新插件立刻出现在列表里
        PluginLoader::flush();
        Hook::reset();

        return [true, '插件「' . ($manifest['title'] ?? $name) . '」已上传，在列表里点「启用」即可挂载', $name];
    }

    /**
     * 插件后台页面地址
     * @param string $name
     * @param string $view
     * @return string
     */
    public static function pageUrl(string $name, string $view = 'index'): string
    {
        if ($view === '') {
            return '';
        }
        if ($view === 'settings') {
            return '/app/toolcms/admin/plugins/settings?name=' . rawurlencode($name);
        }
        return '/app/toolcms/admin/plugins/page?name=' . rawurlencode($name) . '&view=' . rawurlencode($view);
    }

    /**
     * 清单里的第一个后台页面
     * @param array $manifest
     * @return string
     */
    public static function firstView(array $manifest): string
    {
        foreach ((array)($manifest['admin'] ?? []) as $item) {
            if (!empty($item['view'])) {
                return (string)$item['view'];
            }
            // 只声明了 action 的页面，按 index 访问
            if (!empty($item['action'])) {
                return 'index';
            }
        }
        return '';
    }

    /**
     * 扩展管理里的插件入口菜单，只收 builtin 系统插件（例如插件市场）。
     *
     * 普通业务插件（站群、数据库等）的后台页面统一放到「插件配置」，
     * 没有启用的插件不生成菜单，避免出现点进去只提示「插件未启用」的死入口。
     *
     * @return array<int, array>
     */
    public static function adminMenus(): array
    {
        $items = [];
        foreach (PluginLoader::enabledManifests() as $name => $manifest) {
            // 普通业务插件的页面统一进「插件配置」；扩展管理只保留插件市场等系统入口。
            if (empty($manifest['builtin'])) {
                continue;
            }
            if (!self::canAccess($name)) {
                continue;
            }
            $view = self::firstView((array)$manifest);
            if ($view === '') {
                continue;
            }
            $items[] = [
                'title' => (string)($manifest['title'] ?? $name),
                'key' => 'extension.plugin.' . $name,
                'icon' => (string)($manifest['icon'] ?? 'layui-icon-app'),
                'permission' => 'system.plugin',
                'href' => self::pageUrl($name, $view),
            ];
        }
        return $items;
    }

    /**
     * 当前管理员能否访问该插件页面
     * @param string $name
     * @return bool
     */
    public static function canAccess(string $name): bool
    {
        return AdminAuth::can('system.plugin');
    }

    /**
     * 插件后台页面的图标：优先用 plugin.php 里显式声明的 icon，
     * 没写时按常见视图名给一个语义相近的默认图标，避免二级菜单出现空图标。
     *
     * @param string $view
     * @return string
     */
    protected static function adminPageIcon(string $view): string
    {
        $icons = [
            'index' => 'layui-icon-app',
            'content' => 'layui-icon-share',
            'seo' => 'layui-icon-template-1',
            'config' => 'layui-icon-set',
            'restore' => 'layui-icon-refresh-3',
            'list' => 'layui-icon-list',
            'log' => 'layui-icon-log',
            'logs' => 'layui-icon-log',
            'stats' => 'layui-icon-chart',
            'import' => 'layui-icon-upload',
            'export' => 'layui-icon-download-circle',
        ];
        return $icons[$view] ?? 'layui-icon-circle-dot';
    }

    /**
     * 一级「插件配置」菜单：每个已启用插件一个分组，里面放它声明的后台页面和设置页。
     * builtin 系统插件（插件市场等）不在这里重复出现，仍归「扩展管理」。
     *
     * @return array
     */
    public static function settingsMenu(): array
    {
        $children = [];
        foreach (PluginLoader::enabledManifests() as $name => $manifest) {
            if (!empty($manifest['builtin']) || !self::canAccess($name)) {
                continue;
            }
            $pages = [];
            foreach ((array)($manifest['admin'] ?? []) as $item) {
                $view = trim((string)($item['view'] ?? ''));
                if ($view === '' && !empty($item['action'])) {
                    $view = 'index';
                }
                if ($view === '') {
                    continue;
                }
                $pages[] = [
                    'title' => (string)($item['title'] ?? $view),
                    'key' => 'plugin.' . $name . '.page.' . $view,
                    'icon' => (string)($item['icon'] ?? self::adminPageIcon($view)),
                    'permission' => 'system.plugin',
                    'href' => self::pageUrl($name, $view),
                    'sort' => (int)($item['sort'] ?? 0),
                ];
            }
            if (self::hasSettingsPage($name, $manifest)) {
                $pages[] = [
                    'title' => '插件设置',
                    'key' => 'plugin.' . $name . '.settings',
                    'icon' => 'layui-icon-set',
                    'permission' => 'system.plugin',
                    'href' => self::pageUrl($name, 'settings'),
                    'sort' => 0,
                ];
            }
            if (!$pages) {
                continue;
            }
            $children[] = [
                'title' => (string)($manifest['title'] ?? $name),
                'key' => 'plugin.' . $name,
                'icon' => (string)($manifest['icon'] ?? 'layui-icon-app'),
                'permission' => 'system.plugin',
                'children' => $pages,
            ];
        }
        if (!$children) {
            return [];
        }
        return [
            'title' => '插件配置',
            'key' => 'plugin-config',
            'icon' => 'layui-icon-slider',
            'children' => $children,
        ];
    }

    /**
     * 插件是否声明了设置项并真的提供了设置视图
     * @param string $name
     * @param array $manifest
     * @return bool
     */
    public static function hasSettingsPage(string $name, array $manifest): bool
    {
        if (empty($manifest['settings'])) {
            return false;
        }
        return is_file(PluginLoader::pluginPath($name) . '/admin/view/settings.blade.php');
    }

    /**
     * 执行安装脚本
     * @param string $name
     * @param array $manifest
     * @param array $entry 原状态
     * @return array [bool $ok, string $msg]
     */
    protected static function runInstall(string $name, array $manifest, array $entry): array
    {
        $dir = PluginLoader::pluginPath($name);

        $sqlFile = $dir . '/' . ($manifest['install_sql'] ?: 'install.sql');
        $errors = [];
        if (is_file($sqlFile)) {
            $errors = self::runSql($sqlFile);
        }
        if ($errors) {
            return [false, '建表 SQL 执行失败：' . implode('；', array_slice($errors, 0, 3))];
        }

        if (!self::callLifecycle($manifest, 'install', $name)) {
            return [false, '插件安装脚本（Plugin::install）执行失败，详情见 runtime/log'];
        }

        $state = PluginLoader::state();
        $state['state'][$name] = array_merge($entry, [
            'installed' => true,
            'installed_at' => date('Y-m-d H:i:s'),
            'version' => (string)$manifest['version'],
        ]);
        if (!PluginLoader::saveState($state)) {
            return [false, '写入 config/plugins.json 失败，请检查 plugin/toolcms/config 目录权限'];
        }
        return [true, '安装完成'];
    }

    /**
     * 执行卸载脚本：优先 uninstall.sql，没有则按 install.sql 生成 DROP
     * @param string $name
     * @param array $manifest
     * @return string[] 失败语句
     */
    protected static function runUninstallSql(string $name, array $manifest): array
    {
        $dir = PluginLoader::pluginPath($name);
        $uninstall = $dir . '/' . ($manifest['uninstall_sql'] ?: 'uninstall.sql');
        if (is_file($uninstall)) {
            return self::runSql($uninstall);
        }
        $install = $dir . '/' . ($manifest['install_sql'] ?: 'install.sql');
        if (!is_file($install)) {
            return [];
        }
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', (string)file_get_contents($install), $m);
        $sql = '';
        foreach (array_unique($m[1] ?? []) as $table) {
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
        }
        if ($sql === '') {
            return [];
        }
        $tmp = $dir . '/.uninstall-' . date('YmdHis') . '.sql';
        @file_put_contents($tmp, $sql);
        $errors = is_file($tmp) ? self::runSql($tmp) : [];
        @unlink($tmp);
        return $errors;
    }

    /**
     * 逐条执行 SQL 文件（与 toolcms 安装脚本同样的宽松策略）
     * @param string $file
     * @return string[] 失败语句的错误信息
     */
    protected static function runSql(string $file): array
    {
        $content = (string)@file_get_contents($file);
        if ($content === '') {
            return [];
        }
        // 去掉整行注释，避免被当成语句执行
        $content = (string)preg_replace('/^\s*--.*$/m', '', $content);
        $errors = [];
        foreach (explode(';', $content) as $sql) {
            $sql = trim($sql);
            if ($sql === '') {
                continue;
            }
            try {
                Db::connection('mysql')->statement($sql);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        return $errors;
    }

    /**
     * 调用插件类的生命周期方法
     * @param array $manifest
     * @param string $method install|uninstall|enable|disable
     * @param string $name
     * @return bool
     */
    protected static function callLifecycle(array $manifest, string $method, string $name): bool
    {
        $class = (string)($manifest['plugin'] ?? '');
        if ($class === '' || !class_exists($class) || !method_exists($class, $method)) {
            return true;
        }
        try {
            $class::$method();
            return true;
        } catch (Throwable $e) {
            Log::error('toolcms plugin lifecycle failed [' . $name . '::' . $method . ']: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return false;
        }
    }

    /**
     * 递归复制目录
     * @param string $src
     * @param string $dst
     * @return bool
     */
    protected static function copyDir(string $src, string $dst): bool
    {
        if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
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
     * 递归删除临时目录
     * @param string $dir
     * @return bool
     */
    protected static function deleteDir(string $dir): bool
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
}
