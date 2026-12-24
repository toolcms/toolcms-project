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

// 汉语文学本地应用防采集守卫：必须排在整页缓存之前，否则缓存命中短路会漏掉采集请求；
// 主应用模式下栏目/详情通配不经过 tool_hanxue 路由组，必须挂全局才能覆盖。
// 守卫内部跳过后台、插件接口、免登录接口与静态资源，未开启直接放行；拦截响应不经过缓存收录。
if (class_exists(\plugin\tool_hanxue\app\middleware\HxGuardMiddleware::class)) {
    $globalMiddlewares[] = \plugin\tool_hanxue\app\middleware\HxGuardMiddleware::class;
}

// 整页缓存 + 管理员调试面板：命中时连防采集、路由、模板与 SQL 都不执行；插件未启用时内部直接放行
if (class_exists(\plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\optimized\middleware\PageCacheMiddleware::class;
}

// 防采集：启用插件后才拦截；插件目录被删除时 class_exists 为 false，直接跳过，不会让站点 500
if (class_exists(\plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class)) {
    $globalMiddlewares[] = \plugin\toolcms\plugins\visitguard\middleware\VisitGuardMiddleware::class;
}

// 本地应用前台 HTML 统一交给插件过滤器（toolcms.front.output）。放在最内层：
// 响应阶段最先执行，先注入 Schema/SEO/换词，再让整页缓存收录过滤后的 HTML，最后由 gzip 压缩
$globalMiddlewares[] = \plugin\toolcms\app\middleware\FrontOutputFilter::class;

return [
    '@' => $globalMiddlewares,
    '' => [
        new CsrfTokenCheck(['admin']),
        new ToolcmsAdminAuth(),
        new LocalAppAdminAuth(),
    ],
];