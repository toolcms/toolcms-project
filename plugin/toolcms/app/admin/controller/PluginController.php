<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\PluginService;
use plugin\toolcms\app\service\PluginLoader;
use support\Request;
use support\Response;

/**
 * 插件管理
 *
 * 插件只对 TOOLCMS 生效：plugins 目录下的插件由这里统一启停、加载钩子和生成设置入口，
 * 不写进 config/plugin，不会被当成 Webman 全局插件。
 *
 * 插件自带的后台页面走 page()，清单里声明的页面文件在
 * plugin/toolcms/plugins/{name}/admin/view/{view}.blade.php
 * 需要自己的接口时走 api()，调用插件类的静态方法。
 */
class PluginController
{
    /**
     * 无需权限验证的方法（登录校验仍然生效）
     * 插件页面统一按 system.plugin 权限判断
     * @var string[]
     */
    protected $noNeedAuth = ['page', 'settings', 'api'];

    /**
     * 插件列表
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        $page = (int)$request->get('page', 0);
        if ($page < 1) {
            // 从插件设置/插件页面返回时没有 page 参数，沿用进入前所在的页码
            $page = (int)$request->cookie('toolcms_plugin_page', 1);
        }
        $page = max(1, $page);
        $limit = (int)$request->get('limit', 0);
        if (!in_array($limit, [10, 20, 30, 50], true)) {
            // 没带 limit 时沿用上次选择，避免从插件设置页返回后重置为 10
            $limit = (int)$request->cookie('toolcms_plugin_limit', 10);
        }
        $perPage = in_array($limit, [10, 20, 30, 50], true) ? $limit : 10;
        $all = PluginService::plugins();
        $total = count($all);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min($page, $lastPage);
        $plugins = array_slice($all, ($page - 1) * $perPage, $perPage, true);

        // 钩子汇总按全部插件统计，不能只看当前分页，否则第 1 页全是 0，
        // 底部却列出全站已注册的钩子，看起来像数量不一致。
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
        // 页面本身也写入一次，避免只依赖前端脚本；会话 cookie 用于从设置页返回时恢复页码
        $response->cookie('toolcms_plugin_page', (string)$page, null, '/', '', false, false, 'Lax');
        $response->cookie('toolcms_plugin_limit', (string)$perPage, 2592000, '/', '', false, false, 'Lax');

        return $response;
    }

    /**
     * 启用插件（未安装会先安装）
     * @param Request $request
     * @return Response
     */
    public function enable(Request $request): Response
    {
        [$ok, $msg] = PluginService::enable((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * 停用插件
     * @param Request $request
     * @return Response
     */
    public function disable(Request $request): Response
    {
        [$ok, $msg] = PluginService::disable((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * 卸载插件（清数据表与设置，保留目录）
     * @param Request $request
     * @return Response
     */
    public function uninstall(Request $request): Response
    {
        [$ok, $msg] = PluginService::uninstall((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * 删除插件（目录移入 plugins/.trash）
     * @param Request $request
     * @return Response
     */
    public function remove(Request $request): Response
    {
        [$ok, $msg] = PluginService::remove((string)$request->post('name', ''));
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * 上传 zip 插件包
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
     * 插件设置页 / 保存设置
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
        // 设置页由插件自己维护，TOOLCMS 不再提供通用设置页
        $pluginSettingsView = PluginLoader::pluginPath($name) . '/admin/view/settings.blade.php';
        if (!is_file($pluginSettingsView)) {
            return $this->deny($request, '插件未提供设置页：admin/view/settings.blade.php');
        }

        return view('/plugin/toolcms/plugins/' . $name . '/admin/view/settings', $data);
    }

    /**
     * 插件自定义后台页面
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

        // 清单里声明了 action 时优先走插件类方法，页面逻辑交给插件自己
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
     * 插件自定义接口：调用插件类里同名的静态方法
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
     * 统一的拒绝响应：页面请求给 HTML，接口给 JSON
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
