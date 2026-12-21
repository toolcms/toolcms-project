<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\service\PluginLoader;
use support\Log;
use support\Request;
use support\Response;
use Throwable;

/**
 * TOOLCMS 插件前台入口
 *
 * 地址：/app/toolcms/plugins/{插件目录名}/{动作}
 * 动作由插件目录下的 front.php 提供，返回一个 [动作 => callable] 的数组：
 *
 *   // plugin/toolcms/plugins/sample/front.php
 *   return [
 *       'index' => function (\support\Request $request, array $plugin) {
 *           return '<h1>hello</h1>';
 *       },
 *   ];
 *
 * 这层入口在 webman 启动时就注册好了，插件启用后即可访问，
 * 不需要为每个插件单独注册路由，也不用重载进程。
 */
class PluginFrontController
{
    /**
     * 插件前台页面默认公开访问（sitemap、feed、统计回调这类场景）
     * 需要登录才能看的插件，在 front.php 里自行判断 session('user')
     * @var string
     */
    protected $noNeedLogin = '*';

    /**
     * 执行插件前台动作
     * @param Request $request
     * @param string $name
     * @param string $action
     * @return Response
     */
    public function run(Request $request, string $name, string $action = 'index'): Response
    {
        if (!PluginLoader::isValidName($name)) {
            return response('plugin not found', 404);
        }
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null || !PluginLoader::isEnabled($name)) {
            return response('plugin not found', 404);
        }
        if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/', $action)) {
            $action = 'index';
        }

        $file = PluginLoader::pluginPath($name) . '/front.php';
        if (!is_file($file)) {
            return response('plugin page not found', 404);
        }
        try {
            $handlers = require $file;
        } catch (Throwable $e) {
            Log::error('toolcms plugin front failed [' . $name . ']: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return response('plugin error', 500);
        }
        if (!is_array($handlers)) {
            return response('plugin page not found', 404);
        }
        $handler = $handlers[$action] ?? null;
        if (!is_callable($handler)) {
            return response('plugin page not found', 404);
        }

        try {
            $result = $handler($request, $manifest);
        } catch (Throwable $e) {
            Log::error('toolcms plugin front action failed [' . $name . '/' . $action . ']: ' . $e->getMessage());
            return response('plugin error', 500);
        }

        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result)) {
            return response($result);
        }
        if (is_array($result)) {
            return json($result);
        }
        return response((string)$result);
    }
}
