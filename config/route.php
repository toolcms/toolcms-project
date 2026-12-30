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

// Front-end entries and editor static assets of TOOLCMS built-in plugins: these must not depend on
// whether TOOLCMS is deployed standalone; otherwise, when coexisting with ACMS, MCP/editor URLs would 404.
Route::any('/app/toolcms/plugins/{name}', [\plugin\toolcms\app\controller\PluginFrontController::class, 'run']);
Route::any('/app/toolcms/plugins/{name}/{action}', [\plugin\toolcms\app\controller\PluginFrontController::class, 'run']);
Route::get('/app/toolcms/editor/asset/{name}/{path:.*}', [\plugin\toolcms\app\controller\EditorAssetController::class, 'serve']);
Route::get('/app/toolcms/editor/asset/{name}', [\plugin\toolcms\app\controller\EditorAssetController::class, 'serve']);

// Front-end routes of TOOLCMS built-in plugins (sitemap.xml, /api/article/*, etc.) must be registered
// before the wildcard routes of other applications; otherwise ACMS variable routes such as /{slug} would
// match first, and Webman would refuse to register the static routes.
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








