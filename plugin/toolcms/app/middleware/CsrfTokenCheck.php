<?php

namespace plugin\toolcms\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class CsrfTokenCheck implements MiddlewareInterface
{
    /**
     * Excluded apps
     * @var array
     */
    protected $excludedApps = [];

    /**
     * Constructor
     */
    public function __construct($excludedApps = [])
    {
        $this->excludedApps = $excludedApps;
    }
    // HTTP methods that require CSRF verification
    protected $methodsToVerify = ['POST', 'PUT', 'PATCH', 'DELETE'];

    // Add this in the CsrfTokenCheck middleware:
    public function process(Request $request, callable $handler): Response
    {
        // If the current request's app is in the exclusion list, ignore it
        if (in_array($request->app, $this->excludedApps)) {
            return $handler($request);
        }
        // Plugin front-end entries use token auth and skip admin CSRF; allow /app/toolcms/plugins/* through
        if (str_starts_with((string)$request->path(), '/app/toolcms/plugins/')) {
            return $handler($request);
        }
        // Off-site cache clearing carries only a dedicated token and does not depend on the admin session; it skips CSRF
        if ($request->path() === '/app/toolcms/cache/clear') {
            return $handler($request);
        }
        // The existing forms of the standalone TOOLCMS admin are not yet uniformly covered by global CSRF; login and install are validated separately by their controllers
        if (str_starts_with((string)$request->path(), '/app/toolcms/admin')) {
            return $handler($request);
        }
        // Sibling local-app admin is uniformly authenticated by LocalAppAdminAuth; they keep their original forms and are not forced onto TOOLCMS CSRF
        if (preg_match('#^/app/[a-z][a-z0-9_]{1,29}/admin(?:/|$)#', (string)$request->path())) {
            return $handler($request);
        }
        // Content API uses API Token auth and does not go through admin CSRF
        if (str_starts_with((string)$request->path(), '/api/article/')) {
            return $handler($request);
        }
        // MCP uses an independently generated token for auth and does not go through admin CSRF
        if (str_starts_with((string)$request->path(), '/api_mcp/')) {
            return $handler($request);
        }
        // Plugin front-end APIs (e.g. online chat /livechat/api/*), called anonymously by visitors, skip admin CSRF
        if (str_starts_with((string)$request->path(), '/livechat/')) {
            return $handler($request);
        }
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            $token = $request->header('X-CSRF-TOKEN') ?? '';
            $sessionToken = $request->session()->get('csrf_token');

            if (empty($token) || !hash_equals($sessionToken, $token)) {
                return json(['code' => 419, 'msg' => 'CSRF token invalid'], 320);
            }
        }

        return $handler($request);
    }
}
