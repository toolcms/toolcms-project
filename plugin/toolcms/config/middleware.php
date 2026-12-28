<?php

use plugin\toolcms\app\middleware\CsrfTokenCheck;
use plugin\toolcms\app\middleware\LocalAppAdminAuth;
use plugin\toolcms\app\middleware\ToolcmsAdminAuth;

/*
 * '@' 是 Webman 的全局中间件分组：对所有插件与所有应用的路由生效。
 * '' 只对 TOOLCMS 自己（plugin=toolcms）的路由生效。
 *
 * 整页缓存、防采集、gzip、站群启停都必须在 '@' 里，否则本地应用（plugin/tool_*）的前台
 * 一条都走不到 —— 表现就是 optimized 后台有调试面板、前台没有，缓存也永远不命中。
 */
$globalMiddlewares = [];

// gzip 响应压缩：放在最外层，缓存命中、404、后台等响应统一按 Accept-Encoding 压缩
if (class_exists(\plugin\toolcms\plugins\gzip\middleware\GzipMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\gzip\middleware\GzipMiddleware::class;
}

// 站群分站启停：放在整页缓存之前，停用站点直接 404，不能回落到主站或读缓存
if (class_exists(\plugin\toolcms\plugins\sitegroup\middleware\SiteStatusMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\sitegroup\middleware\SiteStatusMiddleware::class;
}

// 通用防采集（visitguard）：TOOLCMS 唯一的防采集实现，对所有本地应用（tool_*）统一生效，
// 必须排在整页缓存之前，否则 PageCache 命中后短路会绕过计数/拦截；根模式 fallback 页不经过
// 全局中间件，另在 plugin/toolcms/config/route.php 用 Guard::handle 包裹兜底。
if (class_exists(\plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class;
}

// 整页缓存 + 管理员调试面板：命中时连路由、模板与 SQL 都不执行（防采集已在更外层完成）；插件未启用时内部直接放行
if (class_exists(\plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class;
}

// 本地应用前台 HTML 统一交给插件过滤器（toolcms.front.output）。放在最内层：
// 响应阶段最先执行，先注入 Schema/SEO/换词，再让整页缓存收录过滤后的 HTML，最后由 gzip 压缩。
// 根模式 Route::fallback 不经过本中间件，由 plugin/toolcms/config/route.php 的 $filteredRun
// 复用 FrontOutputFilter::filter() 兜底，保证根模式 tool_* 与显式路由走同一套输出过滤。
$globalMiddlewares[] = \plugin\toolcms\app\middleware\FrontOutputFilter::class;

return [
    '@' => $globalMiddlewares,
    '' => [
        new CsrfTokenCheck(['admin']),
        new ToolcmsAdminAuth(),
        new LocalAppAdminAuth(),
    ],
];