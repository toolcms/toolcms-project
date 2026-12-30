<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\support\TcRuntime;
use Webman\Http\Request;
use Webman\Http\Response;
use Throwable;

/**
 * Admin runtime gate for TOOLCMS.
 *
 * Mounted on the /app/toolcms/admin route group (outside the CsrfGuard layer,
 * matching the sibling tool_hanxue HxRuntimeAdmin wiring). While the runtime
 * record is not configured:
 *  - browser GET requests receive the self-contained entry page (503);
 *  - AJAX / non-GET requests receive a JSON 503 so the admin UI can show a
 *    friendly message instead of a broken page.
 *
 * The entry page and its save endpoint are registered OUTSIDE this gate in
 * config/route.php (/app/toolcms/admin/entry and /entrySave), mirroring
 * tool_hanxue, so an administrator can always log in and store a code. The
 * OPEN_PATHS list below therefore only keeps the login/install endpoints
 * reachable for first-run and session-expired situations.
 */
class TcRuntimeAdmin
{
    /**
     * Exact path prefixes that stay reachable without a valid runtime record.
     * Only login/install endpoints are listed: the entry routes are mounted
     * outside this middleware instead of being whitelisted here.
     *
     * @var string[]
     */
    private const OPEN_PATHS = [
        '/app/toolcms/admin/login',
        '/app/toolcms/admin/logout',
        '/app/toolcms/admin/captcha',
        '/app/toolcms/admin/install',
    ];

    public function process(Request $request, callable $handler): Response
    {
        if ($this->isOpen($request) || TcRuntime::runtimeStatus()) {
            return $handler($request);
        }

        // Browser navigation gets the entry page; everything else gets JSON.
        if ($request->method() !== 'GET' || $this->wantsJson($request)) {
            $payload = json_encode([
                'code' => 1,
                'msg' => '访问凭证尚未配置，请先打开站点入口（/app/toolcms/admin/entry）完成配置。',
            ], JSON_UNESCAPED_UNICODE);
            return response($payload, 503, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        return $this->entryResponse($request);
    }

    /**
     * Whitelist match after normalizing the path (leading/trailing slash).
     */
    private function isOpen(Request $request): bool
    {
        $path = '/' . trim((string) $request->path(), '/');
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }
        foreach (self::OPEN_PATHS as $open) {
            // Prefix match keeps the whole install family reachable on a fresh
            // non-loopback install (/install, /install/test, /install/run);
            // mirrors CsrfGuard::isExcept(). Exact match covers the path itself.
            if ($path === $open || str_starts_with($path, $open . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Render the entry page with an explicit plugin/app so resolution
     * does not depend on request attributes being populated in middleware.
     */
    private function entryResponse(Request $request): Response
    {
        try {
            $vars = [
                'entryMeta' => TcRuntime::meta(),
                'entryHosts' => TcRuntime::hostText(),
                'entryExpire' => TcRuntime::expireText(),
                'csrfToken' => TcRuntime::csrfToken($request),
            ];

            $rendered = view('entry/index', $vars, 'admin', 'toolcms');
            if ($rendered instanceof Response) {
                return $rendered
                    ->withStatus(503)
                    ->withHeader('Cache-Control', 'no-store');
            }
            return response((string) $rendered, 503, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Cache-Control' => 'no-store',
            ]);
        } catch (Throwable $e) {
            // Never turn a view problem into a raw 500; show a neutral page.
            return response(
                TcRuntime::noticeHtml('访问凭证未配置', '请先完成本站访问凭证配置后再进入后台。'),
                503,
                ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']
            );
        }
    }

    /**
     * Detect AJAX / JSON clients without relying on a framework-specific helper.
     */
    private function wantsJson(Request $request): bool
    {
        if (strcasecmp((string) $request->header('x-requested-with'), 'XMLHttpRequest') === 0) {
            return true;
        }
        $accept = (string) $request->header('accept');
        return stripos($accept, 'application/json') !== false;
    }
}
