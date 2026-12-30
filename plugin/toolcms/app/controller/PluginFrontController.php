<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\service\PluginLoader;
use support\Log;
use support\Request;
use support\Response;
use Throwable;

/**
 * TOOLCMS plugin front-end entry.
 *
 * URL: /app/toolcms/plugins/{plugin-dir}/{action}
 * Actions are provided by front.php in the plugin directory, which returns an array of [action => callable]:
 *
 *   // plugin/toolcms/plugins/sample/front.php
 *   return [
 *       'index' => function (\support\Request $request, array $plugin) {
 *           return '<h1>hello</h1>';
 *       },
 *   ];
 *
 * This entry is registered at webman startup, so it is reachable as soon as a plugin is enabled;
 * there is no need to register routes per plugin or reload the process.
 */
class PluginFrontController
{
    /**
 * Plugin front-end pages are public by default (sitemap, feed, stats callbacks, etc.).
 * Plugins that require login should check session('user') themselves in front.php.
 * @var string
 */
    protected $noNeedLogin = '*';

    /**
     * Execute a plugin front-end action.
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
