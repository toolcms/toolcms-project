<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\service\Hook;
use support\Context;
use support\Log;
use support\Request;
use Throwable;
use Webman\Http\Response;

/**
 * 本地应用（plugin/tool_*）前台 HTML 的插件过滤器出口。
 *
 * TOOLCMS 自己的主题渲染在 ThemeService 里触发 toolcms.front.output，
 * 而本地应用各自渲染模板后直接 response()，走不到这条链路，
 * 于是 Schema / SEO / HTML 压缩 / 静态缓存 / 换词 / 客服挂件 等插件
 * 在本地应用前台全部“看起来没启用”。
 *
 * 这里作为全局中间件（放在列表最后，即响应阶段最先执行）统一补上：
 * 先过滤 HTML，再交给 optimized 整页缓存落盘，最后由 gzip 压缩。
 *
 * 本地应用若在控制器里已经自行过滤（主应用模式走 fallback 路由时不经过中间件），
 * 可写 Context::set('toolcms.front.filtered', true)，此处会跳过，避免重复注入。
 */
class FrontOutputFilter
{
    public function process(Request $request, callable $handler)
    {
        /** @var Response $response */
        $response = $handler($request);

        try {
            if (!$this->shouldFilter($request, $response)) {
                return $response;
            }
            $html = (string) $response->rawBody();
            if ($html === '' || stripos($html, '</head>') === false) {
                return $response;
            }
            $context = [
                'theme' => 'local',
                'template' => (string) (Context::get('toolcms.front.template') ?: ''),
                'data' => (array) (Context::get('toolcms.front.data') ?: []),
                'url' => '/' . ltrim((string) $request->path(), '/'),
            ];
            $filtered = Hook::filter('toolcms.front.output', $html, $context);
            if (is_string($filtered) && $filtered !== $html) {
                $response->withBody($filtered);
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
        // 后台页面不注入前台插件输出
        if (preg_match('#(^|/)admin(/|$)#i', $path)) {
            return false;
        }
        // TOOLCMS 自己的前台已在 ThemeService 里过滤过，避免重复注入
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