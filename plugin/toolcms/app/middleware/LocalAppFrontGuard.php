<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\admin\service\LocalApps;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * Local-app front-end guard.
 *
 * Sibling apps' front-end routes are registered uniformly at startup, but an app may not be installed or may have been disabled,
 * so every app's front-end route group mounts this middleware and checks enable/disable status at request time.
 *
 * Usage: Route::group('/zidian', ...)->middleware(new LocalAppFrontGuard('tool_guoxue'));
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
