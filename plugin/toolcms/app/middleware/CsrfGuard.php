<?php

namespace plugin\toolcms\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 后台写操作 CSRF 防护（通用、可配置，toolcms 与 tool_hanxue 后台共用一份实现）。
 *
 * 设计要点：
 *  - Token 与当前 Session 绑定（存文件会话，按会话隔离；不写入 Redis 等共享缓存，
 *    避免多实例复用同一 token）；
 *  - 校验 POST/PUT/PATCH/DELETE 等写方法，token 依次取自表单 _token、X-XSRF-TOKEN、
 *    X-CSRF-TOKEN 请求头、query _token（兜底），使用 hash_equals 恒定时间比较；
 *  - 对后台 HTML 响应自动注入 meta + 原生 JS：提交前给所有非 GET 表单补 _token，并劫持
 *    fetch / XMLHttpRequest（覆盖 jQuery $.ajax/$.post、layui 与原生 fetch），同时对 419
 *    响应做统一的“过期刷新”兜底；
 *  - 仅对 $prefix 命中的后台路径生效；$except 中的路径（如登录/安装，各自已有独立 token）
 *    整体跳过校验与注入，避免出现重复 _token；
 *  - 配置 $authSessionKey 后，完全没有该登录态的匿名请求直接放行给认证中间件短路
 *    （返回 401/跳登录），与路由中间件注册顺序解耦，避免未登录先收到 419；
 *  - 对 JSON / 文件 / 重定向 / 无注入点的片段不做改写。
 *
 * 与既有 CsrfTokenCheck 的区别：CsrfTokenCheck 负责前台会员/API 并对 /app/toolcms/admin
 * 与兄弟应用后台显式放行；本中间件只挂后台路由组内层，补齐后台业务表单的 token 校验。
 *
 * PHP 8.1+ 兼容。
 */
class CsrfGuard implements MiddlewareInterface
{
    /** 受保护的路径前缀，例如 /app/toolcms/admin */
    protected string $prefix;

    /** 跳过校验与注入的路径前缀（精确目录前缀，命中自身或其下子路径） */
    protected array $except;

    /** Session 中存放 token 的键名 */
    protected string $sessionKey;

    /**
     * 后台登录态 session 键（可选）。配置后，若请求完全没有该登录态则视为匿名请求，
     * 直接放行给认证中间件处理（401/跳登录），避免 CSRF 先于鉴权拦截。
     */
    protected string $authSessionKey;

    /** 不做 CSRF 校验的安全方法（幂等只读） */
    protected array $safeMethods = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        string $prefix,
        array $except = [],
        string $authSessionKey = '',
        string $sessionKey = 'csrf_token'
    ) {
        $this->prefix = rtrim($prefix, '/');
        $this->except = array_map(static fn($p) => rtrim((string) $p, '/'), $except);
        $this->authSessionKey = $authSessionKey;
        $this->sessionKey = $sessionKey;
    }

    public function process(Request $request, callable $handler): Response
    {
        $path = (string) $request->path();

        // 前缀守卫：非本后台路径直接放行，绝不影响前台匿名请求。
        if (!$this->pathMatchesPrefix($path, $this->prefix)) {
            return $handler($request);
        }

        // 登录 / 安装 / 验证码 / 登出等例外路径：不校验、不注入（它们自管 token 或为 GET）。
        if ($this->isExcept($path)) {
            return $handler($request);
        }

        $session = $request->session();

        // 匿名请求（无后台登录态）不做 CSRF 拦截，交给认证中间件返回 401/跳登录；
        // 这样无论路由中间件注册顺序如何，未登录都不会先得到 419。
        if ($this->authSessionKey !== '' && !$session->get($this->authSessionKey)) {
            return $handler($request);
        }

        $token = $session->get($this->sessionKey);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set($this->sessionKey, $token);
        }

        $method = strtoupper((string) $request->method());
        if (!in_array($method, $this->safeMethods, true)) {
            $sent = (string) ($request->post('_token') ?? '');
            if ($sent === '') {
                $sent = (string) ($request->header('x-xsrf-token') ?? '');
            }
            if ($sent === '') {
                $sent = (string) ($request->header('x-csrf-token') ?? '');
            }
            if ($sent === '') {
                $sent = (string) ($request->get('_token') ?? '');
            }
            if ($sent === '' || !hash_equals($token, $sent)) {
                return $this->reject($request);
            }
        }

        /** @var Response $response */
        $response = $handler($request);

        if ($this->shouldInject($response)) {
            $response = $this->inject($response, $token);
        }

        return $response;
    }

    protected function pathMatchesPrefix(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    protected function isExcept(string $path): bool
    {
        foreach ($this->except as $except) {
            if ($except === '') {
                continue;
            }
            if ($path === $except || str_starts_with($path, $except . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * 校验失败响应：AJAX / JSON 返回 419 JSON；普通表单返回自包含中文提示页。
     */
    protected function reject(Request $request): Response
    {
        $accept = strtolower((string) $request->header('accept'));
        $contentType = strtolower((string) $request->header('content-type'));
        $isAjax = strtolower((string) $request->header('x-requested-with')) === 'xmlhttprequest'
            || str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json');

        if ($isAjax) {
            $payload = json_encode([
                'code' => 419,
                'msg'  => 'CSRF token invalid or page expired, please refresh and retry.',
            ], JSON_UNESCAPED_UNICODE);
            return new Response(419, ['Content-Type' => 'application/json; charset=utf-8'], $payload);
        }

        $html = '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>页面已过期</title><style>'
            . 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;background:#f5f6f8;color:#1f2329;}'
            . '.box{max-width:420px;margin:12vh auto;background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:32px 28px;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.08);}'
            . 'h1{font-size:18px;margin:0 0 12px;}p{font-size:14px;line-height:1.8;color:#6b7280;margin:0 0 22px;}'
            . 'button{display:inline-block;height:38px;line-height:36px;padding:0 22px;margin:0 6px;border-radius:6px;font-size:14px;cursor:pointer;border:1px solid #d1d5db;background:#fff;color:#374151;}'
            . '.primary{background:#c9302c;border-color:#c9302c;color:#fff;}'
            . '</style></head><body><div class="box"><h1>安全校验未通过</h1>'
            . '<p>表单令牌缺失或已过期（可能页面停留过久、被刷新，或来自非本站页面）。<br>请返回后台页面刷新后重新提交。</p>'
            . '<button type="button" class="primary" onclick="location.reload()">刷新页面</button>'
            . '<button type="button" onclick="history.back()">返回上一页</button>'
            . '</div></body></html>';

        return response($html, 419, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * 判断响应是否为可注入的 HTML 文档 / 含表单的 HTML 片段。
     */
    protected function shouldInject(Response $response): bool
    {
        $status = (int) $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            return false;
        }

        $contentType = $this->headerString($response, 'Content-Type');
        if ($contentType !== '') {
            $blocked = [
                'application/json', 'text/plain', 'application/xml', 'text/csv',
                'application/octet-stream', 'image/', 'audio/', 'video/', 'font/',
                'text/css', 'application/javascript', 'text/javascript',
                'application/zip', 'application/pdf', 'application/x-gzip',
            ];
            foreach ($blocked as $bad) {
                if (str_contains($contentType, $bad)) {
                    return false;
                }
            }
        }

        $body = (string) $response->rawBody();
        if ($body === '') {
            return false;
        }

        if (preg_match('/<\/head\s*>/i', $body)
            || preg_match('/<body[\s>]/i', $body)
            || preg_match('/<\/body\s*>/i', $body)
            || stripos(ltrim($body), '<!doctype html') === 0
            || stripos(ltrim($body), '<html') === 0
            || preg_match('/<form\b/i', $body)) {
            return true;
        }

        return false;
    }

    /**
     * 将 token meta + 劫持脚本插入 HTML。
     */
    protected function inject(Response $response, string $token): Response
    {
        $body = (string) $response->rawBody();
        $snippet = $this->buildSnippet($token);

        if (preg_match('/<\/head\s*>/i', $body, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $body = substr($body, 0, $pos) . $snippet . substr($body, $pos);
        } elseif (preg_match('/<body[^>]*>/i', $body, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1] + strlen($m[0][0]);
            $body = substr($body, 0, $pos) . $snippet . substr($body, $pos);
        } elseif (preg_match('/<\/body\s*>/i', $body, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $body = substr($body, 0, $pos) . $snippet . substr($body, $pos);
        } else {
            $body = $snippet . $body;
        }

        $response->withBody($body);
        $this->stripPresetContentLength($response);
        return $response;
    }

    /**
     * 生成注入片段（meta + 原生 JS）。JS 用 nowdoc 避免引号转义，token 经 JSON 十六进制转义防止脚本上下文注入。
     */
    protected function buildSnippet(string $token): string
    {
        $tokenJson = json_encode(
            $token,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        $meta = '<meta name="csrf-token" content="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';

        $js = <<<'JS'
<script>(function(){
var TOKEN=__TOKEN_JSON__;
if(window.__CSRF_GUARD__)return;window.__CSRF_GUARD__=1;
function isWrite(m){return m&&m!=="GET"&&m!=="HEAD"&&m!=="OPTIONS";}
function expired(){
  if(window.__csrfExpired)return;window.__csrfExpired=1;
  try{
    if(window.layui&&layui.layer){
      layui.layer.msg("页面已过期，正在刷新…",{icon:2,time:1400});
      setTimeout(function(){location.reload();},1400);
    }else if(window.confirm("页面已过期，点击“确定”刷新页面。")){location.reload();}
  }catch(e){location.reload();}
}
document.addEventListener("submit",function(e){
  var f=e.target;if(!f||f.tagName!=="FORM")return;
  var m=(f.getAttribute("method")||"get").toLowerCase();
  if(m==="get"||m==="head")return;
  var i=f.querySelector('input[name="_token"]');
  if(!i){i=document.createElement("input");i.type="hidden";i.name="_token";f.appendChild(i);}
  i.value=TOKEN;
},true);
if(window.HTMLFormElement&&HTMLFormElement.prototype.submit){
  var _nativeSubmit=HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit=function(){
    try{
      var sm=(this.getAttribute("method")||"get").toLowerCase();
      if(sm!=="get"&&sm!=="head"){
        var si=this.querySelector('input[name="_token"]');
        if(!si){si=document.createElement("input");si.type="hidden";si.name="_token";this.appendChild(si);}
        si.value=TOKEN;
      }
    }catch(e){}
    return _nativeSubmit.apply(this,arguments);
  };
}
if(window.fetch){
  var of=window.fetch;
  window.fetch=function(input,init){
    init=init||{};
    var method=(init.method||(input&&input.method)||"GET").toUpperCase();
    if(isWrite(method)){
      try{
        var h=new Headers(init.headers||(input&&input.headers)||{});
        if(!h.has("X-CSRF-TOKEN"))h.set("X-CSRF-TOKEN",TOKEN);
        init.headers=h;
      }catch(e){}
    }
    var p=of.call(this,input,init);
    if(p&&p.then){p.then(function(r){try{if(r&&r.status===419)expired();}catch(e){}});}
    return p;
  };
}
if(window.XMLHttpRequest){
  var oo=XMLHttpRequest.prototype.open,os=XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.open=function(m,u){this.__csrfMethod=(m||"GET").toUpperCase();return oo.apply(this,arguments);};
  XMLHttpRequest.prototype.send=function(b){
    var x=this;
    if(isWrite(this.__csrfMethod)){
      try{x.setRequestHeader("X-CSRF-TOKEN",TOKEN);}catch(e){}
    }
    x.addEventListener("load",function(){
      try{
        if(x.status===419){expired();return;}
        var ct=x.getResponseHeader("Content-Type")||"";
        if(ct.indexOf("json")>-1&&x.responseText&&x.responseText.indexOf('"code":419')>-1){expired();}
      }catch(e){}
    });
    return os.apply(this,arguments);
  };
}
})();</script>
JS;

        return $meta . str_replace('__TOKEN_JSON__', $tokenJson, $js);
    }

    /**
     * 读取响应头并归一化为字符串（Workerman 同名头可能返回数组）。
     */
    protected function headerString(Response $response, string $name): string
    {
        $value = $response->getHeader($name);
        if (is_array($value)) {
            $value = implode('; ', $value);
        }
        return strtolower(trim((string) $value));
    }

    /**
     * 移除上游可能预设的 Content-Length，避免 withBody 后 Workerman __toString 追加新长度造成重复头；
     * 发送时会按最新 body 重新计算。
     */
    protected function stripPresetContentLength(Response $response): void
    {
        try {
            $ref = new \ReflectionProperty($response, 'headers');
            $headers = $ref->getValue($response);
            if (is_array($headers)) {
                unset($headers['Content-Length'], $headers['content-length']);
                $ref->setValue($response, $headers);
            }
        } catch (\Throwable $e) {
            // 忽略：多数响应本就没有预设 Content-Length
        }
    }
}
