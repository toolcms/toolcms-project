<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\PluginService;
use plugin\toolcms\app\service\PluginLoader;
use support\Request;
use support\Response;

/**
 * Plugin management.
 *
 * Plugins apply only to TOOLCMS: plugins under the plugins directory are uniformly enabled/disabled here, their hooks loaded and settings entries generated,
 * and are not written into config/plugin, so they are not treated as Webman global plugins.
 *
 * Admin pages shipped by a plugin go through page(); page files declared in the manifest live at
 * plugin/toolcms/plugins/{name}/admin/view/{view}.blade.php.
 * When a plugin needs its own endpoints, use api() to call a static method of the plugin class.
 */
class PluginController
{
    /**
     * Methods exempt from permission verification (login checks still apply).
     * Plugin pages are uniformly authorized by the system.plugin permission.
     * @var string[]
     */
    protected $noNeedAuth = ['page', 'settings', 'api'];

    /**
     * Plugin list.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        $page = (int)$request->get('page', 0);
        if ($page < 1) {
            // When returning from plugin settings/pages there is no page parameter; reuse the page number before entering.
            $page = (int)$request->cookie('toolcms_plugin_page', 1);
        }
        $page = max(1, $page);
        $limit = (int)$request->get('limit', 0);
        if (!in_array($limit, [10, 20, 30, 50], true)) {
            // When no limit is provided, reuse the last selection to avoid resetting to 10 after returning from the plugin settings page.
            $limit = (int)$request->cookie('toolcms_plugin_limit', 10);
        }
        $perPage = in_array($limit, [10, 20, 30, 50], true) ? $limit : 10;
        $all = PluginService::plugins();
        $total = count($all);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min($page, $lastPage);
        $plugins = array_slice($all, ($page - 1) * $perPage, $perPage, true);

        // Hook totals are counted across all plugins, not just the current page; otherwise page 1 would all be 0,
        // But the bottom lists all hooks registered site-wide, which makes the counts look inconsistent.
        $registeredHooks = \plugin\toolcms\app\service\Hook::registered();
        $hookPlugins = [];
        foreach ($all as $name => $plugin) {
            if ((int) ($plugin['hook_count'] ?? 0) > 0) {
                $hookPlugins[] = [
                    'name' => $name,
                    'title' => (string) ($plugin['title'] ?? $name),
                    'count' => (int) $plugin['hook_count'],
                ];
            }
        }
        $hookSummary = [
            'listeners' => array_sum($registeredHooks),
            'hooks' => count($registeredHooks),
            'plugins' => $hookPlugins,
        ];

        $response = view('plugins/index', [
            'plugins' => $plugins,
            'hooks' => $registeredHooks,
            'hookSummary' => $hookSummary,
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'lastPage' => $lastPage,
        ]);
        // Write the page itself once too, so it does not rely solely on front-end scripts; the session cookie restores the page number when returning from the settings page.
        $response->cookie('toolcms_plugin_page', (string)$page, null, '/', '', false, false, 'Lax');
        $response->cookie('toolcms_plugin_limit', (string)$perPage, 2592000, '/', '', false, false, 'Lax');

        return $response;
    }

    /**
     * Enable a plugin (installs it first if not installed).
     * @param Request $request
     * @return Response
     */
    public function enable(Request $request): Response
    {
        [$ok, $msg] = PluginService::enable((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Disable a plugin.
     * @param Request $request
     * @return Response
     */
    public function disable(Request $request): Response
    {
        [$ok, $msg] = PluginService::disable((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Uninstall a plugin (drop tables and settings, keep the directory).
     * @param Request $request
     * @return Response
     */
    public function uninstall(Request $request): Response
    {
        [$ok, $msg] = PluginService::uninstall((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Delete a plugin (move its directory into plugins/.trash).
     * @param Request $request
     * @return Response
     */
    public function remove(Request $request): Response
    {
        [$ok, $msg] = PluginService::remove((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Upload a zip plugin package.
     * @param Request $request
     * @return Response
     */
    public function upload(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file || !$file->isValid()) {
            return json(['code' => 1, 'msg' => '没有收到上传文件，或上传失败']);
        }
        [$ok, $msg] = PluginService::upload([
            'tmp_name' => $file->getPathname(),
            'name' => (string)$file->getUploadName(),
            'size' => (int)$file->getSize(),
            'error' => (int)$file->getUploadErrorCode(),
        ]);
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Plugin settings page / save settings.
     * @param Request $request
     * @return Response
     */
    public function settings(Request $request): Response
    {
        $name = (string)$request->input('name', '');
        if (!PluginLoader::isValidName($name) || PluginLoader::manifest($name) === null) {
            return $this->deny($request, '插件不存在');
        }
        if (!PluginService::canAccess($name)) {
            return $this->deny($request, '当前账号没有该插件页面的权限');
        }
        if (!PluginLoader::isEnabled($name)) {
            return $this->deny($request, '插件未启用，请先在插件管理里启用');
        }

        $manifest = PluginLoader::manifest($name);
        if (empty($manifest['settings'])) {
            return $this->deny($request, '该插件没有可配置项');
        }
        if ($request->method() === 'POST') {
            [$ok, $msg] = PluginService::saveSettings($name, (array)$request->post());
            return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
        }

        $data = [
            'name' => $name,
            'plugin' => $manifest,
            'fields' => (array)$manifest['settings'],
            'values' => PluginLoader::settings($name),
            'enabled' => PluginLoader::isEnabled($name),
        ];
        // Settings pages are maintained by the plugin itself; TOOLCMS no longer provides a generic settings page.
        $pluginSettingsView = PluginLoader::pluginPath($name) . '/admin/view/settings.blade.php';
        if (!is_file($pluginSettingsView)) {
            return $this->deny($request, '插件未提供设置页：admin/view/settings.blade.php');
        }

        return view('/plugin/toolcms/plugins/' . $name . '/admin/view/settings', $data);
    }

    /**
     * Plugin custom admin page.
     * @param Request $request
     * @return Response
     */
    public function page(Request $request): Response
    {
        $name = (string)$request->input('name', '');
        if (!PluginLoader::isValidName($name) || PluginLoader::manifest($name) === null) {
            return $this->deny($request, '插件不存在');
        }
        if (!PluginLoader::isEnabled($name)) {
            return $this->deny($request, '插件未启用，请先在插件管理里启用');
        }
        if (!PluginService::canAccess($name)) {
            return $this->deny($request, '当前账号没有该插件页面的权限');
        }

        $manifest = PluginLoader::manifest($name);
        $view = (string)$request->input('view', PluginService::firstView($manifest));

        // When the manifest declares an action, prefer the plugin class method; page logic is left to the plugin itself.
        foreach ((array)($manifest['admin'] ?? []) as $item) {
            $itemView = (string)($item['view'] ?? '');
            if ($itemView === '') {
                $itemView = !empty($item['action']) ? 'index' : '';
            }
            if ($itemView !== $view) {
                continue;
            }
            $class = (string)($manifest['plugin'] ?? '');
            $action = (string)($item['action'] ?? '');
            if ($class !== '' && $action !== '' && class_exists($class) && method_exists($class, $action)) {
                return $class::$action($request, $manifest);
            }
        }

        if (!preg_match('/^[a-z][a-z0-9_-]{0,29}$/', $view)) {
            return $this->deny($request, '页面名不合法');
        }
        $file = PluginLoader::pluginPath($name) . '/admin/view/' . $view . '.blade.php';
        if (!is_file($file)) {
            return $this->deny($request, '插件页面不存在：admin/view/' . $view . '.blade.php');
        }

        return view('/plugin/toolcms/plugins/' . $name . '/admin/view/' . $view, [
            'plugin' => $manifest,
            'settings' => PluginLoader::settings($name),
            'name' => $name,
        ]);
    }

    /**
     * Plugin custom endpoint: call the static method with the same name in the plugin class.
     * @param Request $request
     * @return Response
     */
    public function api(Request $request): Response
    {
        $name = (string)$request->input('name', '');
        $action = (string)$request->input('action', '');
        $manifest = PluginLoader::isValidName($name) ? PluginLoader::manifest($name) : null;
        if ($manifest === null) {
            return json(['code' => 1, 'msg' => '插件不存在']);
        }
        if (!PluginLoader::isEnabled($name)) {
            return json(['code' => 1, 'msg' => '插件未启用']);
        }
        if (!PluginService::canAccess($name)) {
            return json(['code' => 1, 'msg' => '当前账号没有该插件页面的权限']);
        }
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,49}$/', $action)) {
            return json(['code' => 1, 'msg' => '接口名不合法']);
        }

        $class = (string)($manifest['plugin'] ?? '');
        if ($class === '' || !class_exists($class) || !method_exists($class, $action)) {
            return json(['code' => 1, 'msg' => '插件没有实现接口 ' . $action . '()']);
        }
        $result = $class::$action($request, $manifest);
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return json($result);
        }
        if (is_string($result)) {
            return response($result);
        }
        return json(['code' => 1, 'msg' => '插件接口没有返回数据']);
    }

    /**
     * Unified rejection response: HTML for page requests, JSON for API requests.
     * @param Request $request
     * @param string $msg
     * @return Response
     */
    protected function deny(Request $request, string $msg): Response
    {
        if ($request->expectsJson() || $request->method() === 'POST') {
            return json(['code' => 1, 'msg' => $msg]);
        }
        return response('<!DOCTYPE html><html><head><meta charset="utf-8"><title>无法访问</title>'
            . '<link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css"></head>'
            . '<body class="pear-container"><div class="layui-card"><div class="layui-card-body">'
            . '<div class="layui-word-aux" style="padding:24px 8px;">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')
            . '</div></div></div></body></html>', 403);
    }
}
