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
        if (!$response instanceof Response) {
            return $response;
        }
        return $this->filter($request, $response);
    }

    /**
     * 对一个已生成的前台 Response 执行 toolcms.front.output 过滤。
     *
     * 显式路由由本中间件 process() 调用；根模式 Route::fallback 由框架直接调用、不经过
     * '@' 全局中间件，因此 plugin/toolcms/config/route.php 的 fallback 闭包复用本方法补齐
     * 同一套输出处理（HTML 一行压缩、SEO/Schema 注入、换词、客服挂件等），保证所有
     * tool_* 本地应用与站群分站在根模式/子目录模式下行为一致。
     * 任何过滤异常都记录日志并原样返回响应，绝不让输出插件拖垮前台。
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
            // 请求内幂等：本过滤器有两个入口——'@' 中间件 process() 与根模式 fallback 的
            // route.php $filteredRun。无论该请求是否同时经过全局中间件，同一请求只执行一次
            // toolcms.front.output 链，避免 schema/SEO 等非幂等插件被重复注入；与 tool_fcanfa
            // 控制器自行过滤后写入的是同一个 Context 标记（请求结束由框架清理，不跨请求残留）。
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