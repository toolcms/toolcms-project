<?php

use plugin\toolcms\app\middleware\CsrfTokenCheck;
use plugin\toolcms\app\middleware\LocalAppAdminAuth;
use plugin\toolcms\app\middleware\ToolcmsAdminAuth;

/*
 * '@' is the Webman global middleware group: it applies to the routes of every plugin and every app.
 * '' applies only to TOOLCMS's own routes (plugin=toolcms).
 *
 * Full-page cache, anti-scraping, gzip and site-group enable/disable must all live in '@'; otherwise the
 * front end of local apps (plugin/tool_*) is never reached at all - the symptom is that the optimized admin
 * has a debug panel but the front end has none, and cache never hits.
 */
$globalMiddlewares = [];

// gzip response compression: placed at the outermost layer so cache hits, 404s and admin responses are all compressed per Accept-Encoding
if (class_exists(\plugin\toolcms\plugins\gzip\middleware\GzipMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\gzip\middleware\GzipMiddleware::class;
}

// Site-group subsite enable/disable: placed before full-page cache; a disabled site returns 404 directly and must not fall back to the main site or read cache
if (class_exists(\plugin\toolcms\plugins\sitegroup\middleware\SiteStatusMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\sitegroup\middleware\SiteStatusMiddleware::class;
}

// Generic anti-scraping (visitguard): the single anti-scraping implementation in TOOLCMS, applied uniformly to every local app (tool_*),
// Must run before full-page cache, otherwise a PageCache hit short-circuits and bypasses counting/blocking; root-mode fallback pages do not pass through
// Global middleware; the fallback is additionally wrapped with Guard::handle in plugin/toolcms/config/route.php.
if (class_exists(\plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class;
}

// Full-page cache + admin debug panel: on a hit, routing, templates and SQL are all skipped (anti-scraping is handled in an outer layer); when the plugin is disabled it passes through internally
if (class_exists(\plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class;
}

// Local app front-end HTML is handed uniformly to the plugin filter (toolcms.front.output). Placed at the innermost layer:
// Runs first in the response phase: inject Schema/SEO/word replacement, let full-page cache store the filtered HTML, then compress with gzip.
// The root-mode Route::fallback does not pass through this middleware; it is handled by the $filteredRun in plugin/toolcms/config/route.php
// Reuse FrontOutputFilter::filter() as the fallback, ensuring root-mode tool_* and explicit routes share the same output filtering.
$globalMiddlewares[] = \plugin\toolcms\app\middleware\FrontOutputFilter::class;

// Cross-app page TDK fallback: registered after FrontOutputFilter in the chain (inner layer, so it executes first during the response phase).
// Apps that already integrate SeoTdk explicitly at the render exit (including the normalized tool_hanxue, wired via HxRepo::tdkMatch)
// skipped automatically; new tool_* apps that are not integrated match by URI prefix plus the URL-fragment rules configured in the admin, and with no matching rule the response is returned unchanged.
$globalMiddlewares[] = \plugin\toolcms\app\middleware\TdkAutoMiddleware::class;

return [
    '@' => $globalMiddlewares,
    '' => [
        new CsrfTokenCheck(['admin']),
        new ToolcmsAdminAuth(),
        new LocalAppAdminAuth(),
    ],
];