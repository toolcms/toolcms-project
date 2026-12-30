<?php

namespace plugin\toolcms\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * Admin write-operation CSRF protection (generic and configurable; one shared implementation for the toolcms and tool_hanxue admin).
 *
 * Design points:
 *  - The token is bound to the current Session (file sessions, isolated per session; not written to shared caches such as Redis,
 *    avoiding multiple instances reusing the same token);
 *  - Validates write methods such as POST/PUT/PATCH/DELETE; the token is taken in order from the form _token, X-XSRF-TOKEN,
 *    the X-CSRF-TOKEN request header, and query _token (fallback), compared in constant time with hash_equals;
 *  - Automatically injects meta + vanilla JS into admin HTML responses: before submit it adds _token to every non-GET form and hooks
 *    fetch / XMLHttpRequest (covering jQuery $.ajax/$.post, layui and native fetch), and provides a unified "expired, refresh" fallback for 419
 *    responses;
 *  - Applies only to admin paths matched by $prefix; paths in $except (such as login/install, which each have their own token)
 *    skip both validation and injection as a whole, avoiding duplicate _token fields;
 *  - When $authSessionKey is configured, anonymous requests with no such login state are passed straight through to the auth middleware to short-circuit
 *    (return 401 / redirect to login), decoupled from route-middleware registration order so unauthenticated users never receive 419 first;
 *  - Does not rewrite JSON / file / redirect responses or fragments with no injection point.
 *
 * Difference from the existing CsrfTokenCheck: CsrfTokenCheck handles front-end members/APIs and explicitly allows /app/toolcms/admin
 * and sibling-app admin routes; this middleware is mounted only at the inner layer of the admin route group to complete token validation for admin business forms.
 *
 * PHP 8.1+ compatible.
 */
class CsrfGuard implements MiddlewareInterface
{
    /** Protected path prefix, e.g. /app/toolcms/admin */
    protected string $prefix;

    /** Path prefixes that skip validation and injection (exact directory prefix; matches itself or sub-paths) */
    protected array $except;

    /** Session key under which the token is stored */
    protected string $sessionKey;

    /**
     * Admin login-state session key (optional). When configured, a request with no such login state at all is treated as anonymous and
     * passed straight to the auth middleware (401 / login redirect), avoiding CSRF intercepting before authentication.
     */
    protected string $authSessionKey;

    /** Safe methods that skip CSRF validation (idempotent and read-only) */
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

        // Prefix guard: non-admin paths pass through directly and never affect anonymous front-end requests.
        if (!$this->pathMatchesPrefix($path, $this->prefix)) {
            return $handler($request);
        }

        // Exception paths such as login/install/captcha/logout: no validation and no injection (they manage their own token or are GET).
        if ($this->isExcept($path)) {
            return $handler($request);
        }

        $session = $request->session();

        // Anonymous requests (without admin login state) are not CSRF-blocked; they are handed to the auth middleware for 401/login redirect;
        // This way, regardless of route-middleware registration order, unauthenticated requests never receive 419 first.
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
     * Validation-failure response: AJAX/JSON returns a 419 JSON body; a normal form returns a self-contained Chinese-language notice page.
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
     * Determine whether the response is an injectable HTML document / an HTML fragment containing forms.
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
     * Insert the token meta + hooking script into HTML.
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
     * Build the injected snippet (meta + vanilla JS). The JS uses nowdoc to avoid quote escaping, and the token is hex-escaped via JSON to prevent script-context injection.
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
     * Read a response header and normalize it to a string (Workerman may return an array for same-named headers).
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
     * Remove a Content-Length possibly preset upstream, avoiding a duplicate header when Workerman appends a new length after withBody;
     * it is recomputed from the latest body when sending.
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
            // Ignore: most responses do not preset Content-Length in the first place
        }
    }
}
