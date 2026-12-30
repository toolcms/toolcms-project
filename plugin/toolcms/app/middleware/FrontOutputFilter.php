<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\service\Hook;
use support\Context;
use support\Log;
use support\Request;
use Throwable;
use Webman\Http\Response;

/**
 * Plugin-filter exit for the front-end HTML of local apps (plugin/tool_*).
 *
 * TOOLCMS's own theme rendering triggers toolcms.front.output inside ThemeService,
 * whereas local apps render their templates and call response() directly, never reaching this chain,
 * so plugins such as Schema / SEO / HTML compression / static cache / word replacement / customer-service widget
 * all "look disabled" on the local-app front end.
 *
 * As a global middleware (placed last in the list, i.e. first to execute in the response phase), this fills the gap uniformly:
 * filter the HTML first, then hand it to the optimized full-page cache for disk storage, and finally compress with gzip.
 *
 * If a local app has already filtered itself in its controller (in main-app mode the fallback route bypasses the middleware),
 * it can call Context::set('toolcms.front.filtered', true), and this layer skips to avoid duplicate injection.
 */
class FrontOutputFilter
{
    public function process(Request $request, callable $handler)
    {
        /** @var Response $response */
        $response = $handler($request);
        if (!$response instanceof Response) {
            return $response;
        }
        return $this->filter($request, $response);
    }

    /**
     * Run toolcms.front.output filtering on an already-generated front-end Response.
     *
     * Explicit routes call this via the middleware process(); the root-mode Route::fallback is invoked directly by the framework and does not pass through
     * the '@' global middleware, so the fallback closure in plugin/toolcms/config/route.php reuses this method to complete
     * the same output handling (one-line HTML compression, SEO/Schema injection, word replacement, customer-service widget, etc.), ensuring all
     * tool_* local apps and site-group subsites behave consistently in root mode / subdirectory mode.
     * Any filtering exception is logged and the response is returned unchanged; output plugins must never take down the front end.
     */
    public function filter(Request $request, Response $response): Response
    {
        try {
            if (!$this->shouldFilter($request, $response)) {
                return $response;
            }
            $html = (string) $response->rawBody();
            if ($html === '' || stripos($html, '</head>') === false) {
                return $response;
            }
            // Idempotent within a request: this filter has two entry points - the '@' middleware process() and the root-mode fallback
            // route.php $filteredRun. Whether or not the request also passes through the global middleware, it executes only once per request
            // toolcms.front.output chain, avoiding non-idempotent plugins such as schema/SEO being injected twice; with tool_fcanfa
            // When the controller filters by itself it writes the same Context flag (cleared by the framework at request end, no cross-request residue).
            Context::set('toolcms.front.filtered', true);
            $context = [
                'theme' => 'local',
                'template' => (string) (Context::get('toolcms.front.template') ?: ''),
                'data' => (array) (Context::get('toolcms.front.data') ?: []),
                'url' => '/' . ltrim((string) $request->path(), '/'),
            ];
            $filtered = Hook::filter('toolcms.front.output', $html, $context);
            if (is_string($filtered) && $filtered !== $html) {
                $response = $response->withBody($filtered);
            }
        } catch (Throwable $e) {
            Log::error('toolcms front output filter failed: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }

        return $response;
    }

    protected function shouldFilter(Request $request, $response): bool
    {
        if (!$response instanceof Response) {
            return false;
        }
        if (strtoupper((string) $request->method()) !== 'GET') {
            return false;
        }
        $path = ltrim((string) $request->path(), '/');
        // Do not inject front-end plugin output into admin pages
        if (preg_match('#(^|/)admin(/|$)#i', $path)) {
            return false;
        }
        // TOOLCMS's own front end has already been filtered in ThemeService; avoid duplicate injection
        if ($path === 'app/toolcms' || strpos($path, 'app/toolcms/') === 0) {
            return false;
        }
        if ($response->getHeader('X-Toolcms-Rendered')) {
            return false;
        }
        if (Context::get('toolcms.front.filtered')) {
            return false;
        }
        $type = $response->getHeader('Content-Type');
        if (is_array($type)) {
            $type = (string) ($type[0] ?? '');
        }
        $type = trim((string) $type);
        if ($type !== '' && stripos($type, 'text/html') === false) {
            return false;
        }
        return Hook::has('toolcms.front.output');
    }
}