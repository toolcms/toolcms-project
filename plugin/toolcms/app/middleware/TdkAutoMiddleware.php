<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\service\SeoTdk;
use support\Log;
use support\Request;
use Throwable;
use Webman\Http\Response;

/**
 * Page TDK fallback middleware for new tool_* apps (generic capability; no per-app code changes required).
 *
 * How it works:
 *  - Apps that already integrate SeoTdk explicitly at the render exit (apply / applyToVars / applyHtml)
 *    call markHandled() at entry; this middleware detects that and skips them, avoiding duplication with exact template-name/signature matching;
 *  - For not-yet-integrated apps (or a few missed pages), infer the app and group by URI prefix (see SeoTdk::matchAppByUri),
 *    and rewrite the final HTML only when the admin has configured a URL-fragment rule starting with "/" for that app;
 *    with no rules, applyHtml returns the original string and the response body stays byte-identical - zero regression;
 *  - tool_hanxue has been normalized into the center (14 model groups); the front end integrates explicitly via HxRepo::tdkMatch()
 *    and calls markHandled, so this middleware skips it; missed pages are fallback-rewritten only when a "/URL fragment" rule exists.
 *
 * Registration: the '@' chain in plugin/toolcms/config/middleware.php, after FrontOutputFilter
 * (the later the array entry, the earlier it executes in the response phase), so the TDK fallback runs before output filtering,
 * full-page cache and gzip; the rewritten result is stored by cache and compressed.
 */
class TdkAutoMiddleware
{
    public function process(Request $request, callable $handler)
    {
        // Reset on every request in the resident worker, preventing the handled flag from lingering across requests
        SeoTdk::resetHandled();

        /** @var Response $response */
        $response = $handler($request);
        if (!$response instanceof Response) {
            return $response;
        }

        try {
            if (strtoupper((string) $request->method()) !== 'GET') {
                return $response;
            }

            $path = '/' . ltrim((string) $request->path(), '/');

            // Do not inject front-end TDK into admin pages or TOOLCMS's own admin/API routes
            if (preg_match('#(^|/)admin(/|$)#i', $path)
                || strpos($path, '/app/toolcms/') === 0) {
                return $response;
            }

            $type = $response->getHeader('Content-Type');
            if (is_array($type)) {
                $type = (string) ($type[0] ?? '');
            }
            $type = trim((string) $type);
            if ($type !== '' && stripos($type, 'text/html') === false) {
                return $response;
            }

            $guess = SeoTdk::matchAppByUri($path);
            if ($guess === null || SeoTdk::isHandled($guess['app'])) {
                return $response;
            }

            $html = (string) $response->rawBody();
            if ($html === '' || stripos($html, '</head>') === false) {
                return $response;
            }

            if ($response->getStatusCode() === 404) {
                // Unified 404 exit: cross-group find the app's index/404 (tolerates the template name 404 and forcibly overrides the dynamic title);
                // When an app is not configured, fall back to the center's generic 404 TDK and idempotently add noindex (see SeoTdk::notFoundHtml).
                $newHtml = SeoTdk::notFoundHtml(
                    $html,
                    $guess['app'],
                    $guess['group'],
                    ['webname' => $guess['webname']],
                    $path
                );
            } else {
                // Not explicitly integrated: pass empty keys and use only the "/URL fragment" substring rules; webname falls back to the site name from the prefix table
                $newHtml = SeoTdk::applyHtml(
                    $html,
                    $guess['app'],
                    $guess['group'],
                    [],
                    ['webname' => $guess['webname']],
                    $path
                );
            }

            if (is_string($newHtml) && $newHtml !== $html) {
                $response = $response->withBody($newHtml);
            }
        } catch (Throwable $e) {
            Log::error('tdk auto middleware failed: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }

        return $response;
    }
}
