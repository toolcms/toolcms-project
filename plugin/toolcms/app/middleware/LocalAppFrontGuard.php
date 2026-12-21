<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\admin\service\LocalApps;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 本地应用前台守卫。
 *
 * 兄弟应用的前台路由在启动时统一注册，但应用可能尚未安装或已被停用，
 * 所以每个应用的前台路由组都要挂上本中间件，请求时再判断启停状态。
 *
 * 用法：Route::group('/zidian', ...)->middleware(new LocalAppFrontGuard('tool_guoxue'));
 */
class LocalAppFrontGuard implements MiddlewareInterface
{
    protected string $app;

    public function __construct(string $app)
    {
        $this->app = $app;
    }

    public function process(Request $request, callable $handler): Response
    {
        if (!LocalApps::isEnabled($this->app)) {
            return response('应用未安装或未启用', 404);
        }
        return $handler($request);
    }
}
