<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\InstallService;
use plugin\toolcms\app\admin\service\LocalApps;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 本地应用后台鉴权。
 *
 * 只拦截 /app/{app}/admin 下的兄弟应用，不碰 /app/toolcms/admin。
 * 应用未安装或已停用时直接 404，避免“停用了但路由仍可访问”。
 */
class LocalAppAdminAuth implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        $path = (string)$request->path();
        if (!preg_match('#^/app/([a-z][a-z0-9_]{1,29})/admin(?:/|$)#', $path, $matches)) {
            return $handler($request);
        }

        $app = $matches[1];
        if ($app === 'toolcms') {
            return $handler($request);
        }

        if (!LocalApps::isEnabled($app)) {
            if ($request->expectsJson()) {
                return json(['code' => 404, 'msg' => '应用未安装或未启用']);
            }
            return response('应用未安装或未启用', 404);
        }

        $installState = InstallService::state();
        if ($installState === InstallService::STATE_DB_ERROR) {
            return InstallService::databaseUnavailable($request);
        }
        if ($installState === InstallService::STATE_NOT_INSTALLED) {
            return InstallService::redirectToInstall();
        }

        if (!AdminAuth::check()) {
            if ($request->expectsJson() || $request->method() !== 'GET') {
                return json(['code' => 401, 'msg' => '登录已过期，请重新登录']);
            }
            return response(<<<'HTML'
<script>
if (self !== top) { parent.location.href = '/app/toolcms/admin/login'; }
else { location.href = '/app/toolcms/admin/login'; }
</script>
HTML);
        }

        if (!AdminAuth::can('system.plugin')) {
            if ($request->expectsJson()) {
                return json(['code' => 403, 'msg' => '当前角色没有应用管理权限']);
            }
            return response('403 当前角色没有应用管理权限', 403);
        }

        return $handler($request);
    }
}
