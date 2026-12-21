<?php

namespace plugin\toolcms\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class CsrfTokenCheck implements MiddlewareInterface
{
    /**
     * 排除的应用
     * @var array
     */
    protected $excludedApps = [];

    /**
     * 构造函数
     */
    public function __construct($excludedApps = [])
    {
        $this->excludedApps = $excludedApps;
    }
    // 需要验证 CSRF 的 HTTP 方法
    protected $methodsToVerify = ['POST', 'PUT', 'PATCH', 'DELETE'];

    // 在 CsrfTokenCheck 中间件中添加：
    public function process(Request $request, callable $handler): Response
    {
        // 当前请求的应用属于排除列表，则忽略
        if (in_array($request->app, $this->excludedApps)) {
            return $handler($request);
        }
        // 插件前台入口使用 Token 鉴权，不走后台 CSRF；/app/toolcms/plugins/* 放行
        if (str_starts_with((string)$request->path(), '/app/toolcms/plugins/')) {
            return $handler($request);
        }
        // 站外清理缓存只带独立令牌，不依赖后台会话，不走 CSRF
        if ($request->path() === '/app/toolcms/cache/clear') {
            return $handler($request);
        }
        // TOOLCMS 独立后台的既有表单尚未统一接入全局 CSRF，登录与安装由控制器单独校验
        if (str_starts_with((string)$request->path(), '/app/toolcms/admin')) {
            return $handler($request);
        }
        // 本地兄弟应用的后台由 LocalAppAdminAuth 统一鉴权；它们沿用各自原有表单，不强制 TOOLCMS CSRF
        if (preg_match('#^/app/[a-z][a-z0-9_]{1,29}/admin(?:/|$)#', (string)$request->path())) {
            return $handler($request);
        }
        // 内容 API 使用 API Token 鉴权，不走后台 CSRF
        if (str_starts_with((string)$request->path(), '/api/article/')) {
            return $handler($request);
        }
        // MCP 使用后台生成的独立 Token 鉴权，不走后台 CSRF
        if (str_starts_with((string)$request->path(), '/api_mcp/')) {
            return $handler($request);
        }
        // 插件自带的前台接口（如在线客服 /livechat/api/*），访客匿名调用，不走后台 CSRF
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
