<?php
/**
 * This file is part of webman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

use Webman\Route;

// TOOLCMS 内置插件的前台入口与编辑器静态资源：不依赖 TOOLCMS 是否独立部署，
// 否则与 ACMS 共存时 MCP、编辑器等地址会 404。
Route::any('/app/toolcms/plugins/{name}', [\plugin\toolcms\app\controller\PluginFrontController::class, 'run']);
Route::any('/app/toolcms/plugins/{name}/{action}', [\plugin\toolcms\app\controller\PluginFrontController::class, 'run']);
Route::get('/app/toolcms/editor/asset/{name}/{path:.*}', [\plugin\toolcms\app\controller\EditorAssetController::class, 'serve']);
Route::get('/app/toolcms/editor/asset/{name}', [\plugin\toolcms\app\controller\EditorAssetController::class, 'serve']);

// TOOLCMS 内置插件的前台路由（sitemap.xml、/api/article/* 等）必须先于其它应用的通配路由注册，
// 否则会被 ACMS 的 /{slug} 之类变量路由抢先匹配，Webman 会拒绝注册静态路由。
$toolcmsPluginRoot = base_path('plugin/toolcms/plugins');
if (is_dir($toolcmsPluginRoot)) {
    $toolcmsPluginStateFile = base_path('plugin/toolcms/config/plugins.json');
    $toolcmsPluginStates = [];
    if (is_file($toolcmsPluginStateFile)) {
        $decoded = json_decode((string)file_get_contents($toolcmsPluginStateFile), true);
        $toolcmsPluginStates = is_array($decoded['state'] ?? null) ? $decoded['state'] : [];
    }
    foreach (glob($toolcmsPluginRoot . '/*/routes.php') ?: [] as $toolcmsPluginRouteFile) {
        $pluginName = basename(dirname($toolcmsPluginRouteFile));
        if (!($toolcmsPluginStates[$pluginName]['enabled'] ?? false)) {
            continue;
        }
        try {
            require_once $toolcmsPluginRouteFile;
        } catch (\Throwable $e) {
            \support\Log::error('toolcms plugin route early load failed [' . $pluginName . ']: ' . $e->getMessage());
        }
    }
}








