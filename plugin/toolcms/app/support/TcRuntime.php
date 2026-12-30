<?php

namespace plugin\toolcms\app\support;

use Throwable;
use Webman\Http\Request;

/**
 * Per-request runtime access context for TOOLCMS.
 *
 * A signed access record is a compact binary blob (magic "HXRT", an
 * XOR-obfuscated JSON payload and an RSA-SHA256 signature) issued by the
 * offline issuer. Verification is self-contained: the RSA public key is
 * embedded below as two base64 chunks and the local record is stored under
 * data/runtime/site.dat.
 *
 * Loopback hosts (localhost / 127.0.0.1 / ::1 / 0.0.0.0) are treated as local
 * development and always pass, so the local workstation is never locked out.
 *
 * Compatibility notes:
 *  - The binary layout, XOR mask and magic stay identical to the issuer and
 *    to the sibling tool_hanxue implementation (the issuer tool is shared).
 *  - The product tag "toolcms" is checked against the signed payload field
 *    "p"; a record issued for another product can never be imported here.
 *  - Public method names mirror plugin\tool_hanxue\app\support\HxRuntime so
 *    the two products stay aligned (runtimeStatus/meta/expireText/hostText/
 *    importRecord).
 */
class TcRuntime
{
    /** Embedded RSA public key, split into two base64 chunks (P1 + P2). */
    private const CHUNK_A = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAy+l0Rf32wAr1EjV7JAOpQsPiqIU97KjsR0+UBBDus0I14EbqrureFQj3dCvfQPX/muoL7PXpPXqp7anKztki0SL++HzR6wzV0Oajkya/jCd/3ZWaAiW39T2M+M401J8ajKgkTMkXjm9Bn9+5TSjZ7TXK';
    private const CHUNK_B = 'GUCfpfdU7szGJ94LM3C1LmVA1rWlZtSEFNP5ZTzYOkkiEceUHsYTnYfaSe6n70TeYmPDzj6uctPaR9kCGVX2cUUHtHMri2yGd8luhQKUE10At95A7yifMXH4DJazDq1p5axXinF3nyduhgy5hnDB3YZ8EtOzagYtGfVAm9LGAIxCnJ+S5JXfWnuDVmf2nwIDAQAB';

    /** Binary magic shared with the offline issuer (do not change). */
    private const TAG = "\x48\x58\x52\x54";

    /** Repeating XOR mask shared with the offline issuer (do not change). */
    private const MASK = 'T9x2mK4vQ8wZ1cF6';

    /** Signed product identifier; must match the issuer --product value. */
    private const APP_TAG = 'toolcms';

    /** @var array<string,array{ok:bool,meta:array,local:bool,mtime:int,size:int}> */
    private static array $cache = [];

    /** @var array{hosts:string[],until:int,local:bool} */
    private static array $meta = ['hosts' => [], 'until' => 0, 'local' => false];

    /** Runtime status for the current host, scoped to the request. */
    public static function runtimeStatus(?string $host = null): bool
    {
        return self::inspect($host)['ok'];
    }

    /** Read-only context values shown in the admin view; empty when no record is present. */
    public static function meta(): array
    {
        self::inspect(null);
        return self::$meta;
    }

    /** Period label (call after runtimeStatus()). */
    public static function expireText(): string
    {
        self::inspect(null);
        if (self::$meta['local']) {
            return '本地开发环境';
        }
        // No bound hosts means the record is missing/invalid (unconfigured),
        // which must not be confused with a long-lived record (hosts + until=0).
        if (empty(self::$meta['hosts'])) {
            return '—';
        }
        $until = (int) self::$meta['until'];
        if ($until <= 0) {
            return '长期有效';
        }
        return date('Y-m-d', $until);
    }

    /** Bound hosts label (call after runtimeStatus()). */
    public static function hostText(): string
    {
        self::inspect(null);
        return implode(', ', self::$meta['hosts']);
    }

    /**
     * Resolve the CSRF token used by the admin code form.
     *
     * Shares the exact session key of the CsrfGuard middleware so the hidden
     * field rendered by a short-circuited 503 page always matches the token
     * the guard validates on the POST. Existing tokens are never overwritten.
     */
    public static function csrfToken(?Request $request = null): string
    {
        try {
            $request = $request ?? self::currentRequest();
            if ($request === null) {
                return '';
            }
            $session = $request->session();
            if ($session === null) {
                return '';
            }
            $token = $session->get('csrf_token');
            if (!is_string($token) || $token === '') {
                $token = bin2hex(random_bytes(32));
                $session->set('csrf_token', $token);
            }
            return $token;
        } catch (Throwable $e) {
            // Session is optional in some entry contexts; the form can still
            // rely on the CsrfGuard-injected token when available.
            return '';
        }
    }

    /**
     * @return array{ok:bool}
     */
    private static function inspect(?string $host): array
    {
        $current = self::currentHost($host);
        $key = self::norm($current);

        // Without a resolvable host (CLI / malformed request) do not overwrite
        // the last resolved context and never treat it as a foreign host.
        if ($key === '') {
            return ['ok' => false];
        }

        $loopback = self::isLoopback($current);

        if (isset(self::$cache[$key])) {
            $cached = self::$cache[$key];
            // Reuse a cached result only while the backing file is unchanged;
            // otherwise a stale result would survive a record refresh.
            $fresh = !empty($cached['local'])
                || (($cached['mtime'] ?? -1) === self::dataMtime()
                    && ($cached['size'] ?? -1) === self::dataSize());
            if ($fresh) {
                self::$meta = $cached['meta'];
                return ['ok' => $cached['ok']];
            }
            unset(self::$cache[$key]);
        }

        try {
            // Loopback addresses are local development; other hosts are compared to the record.
            if ($loopback) {
                self::$meta = ['hosts' => [], 'until' => 0, 'local' => true];
                return self::record($key, true, self::$meta, true);
            }

            $rec = self::readRecord();
            if ($rec === null) {
                return self::record($key, false, self::emptyMeta(), false);
            }

            $body = self::assembleBody();
            if ($body === null) {
                return self::record($key, false, self::emptyMeta(), false);
            }

            $result = openssl_verify($rec['a'], $rec['b'], $body, OPENSSL_ALGO_SHA256);
            if ($result !== 1) {
                return self::record($key, false, self::emptyMeta(), false);
            }

            $json = $rec['c'];
            $until = (int) ($json['e'] ?? 0);
            if ($until > 0 && time() > $until) {
                return self::record($key, false, self::emptyMeta(), false);
            }

            $hosts = [];
            foreach ((array) ($json['d'] ?? []) as $d) {
                $hosts[] = (string) $d;
            }
            if (!self::hostMatches($current, $hosts)) {
                return self::record($key, false, self::emptyMeta(), false);
            }

            self::$meta = ['hosts' => $hosts, 'until' => $until, 'local' => false];
            return self::record($key, true, self::$meta, false);
        } catch (Throwable $e) {
            // Any unexpected failure defaults to the empty (unconfigured) context.
            return self::record($key, false, self::emptyMeta(), false);
        }
    }

    /**
     * @param array{hosts:string[],until:int,local:bool} $meta
     * @return array{ok:bool}
     */
    private static function record(string $key, bool $ok, array $meta, bool $local): array
    {
        if ($key !== '') {
            self::$cache[$key] = [
                'ok' => $ok,
                'meta' => $meta,
                'local' => $local,
                'mtime' => $local ? 0 : self::dataMtime(),
                'size' => $local ? 0 : self::dataSize(),
            ];
        }
        self::$meta = $meta;
        return ['ok' => $ok];
    }

    /** @return array{hosts:string[],until:int,local:bool} */
    private static function emptyMeta(): array
    {
        return ['hosts' => [], 'until' => 0, 'local' => false];
    }

    private static function currentRequest(): ?Request
    {
        try {
            if (function_exists('request')) {
                $req = request();
                return $req instanceof Request ? $req : null;
            }
        } catch (Throwable $e) {
        }
        return null;
    }

    /** Current request host (scheme, port, trailing dot and www prefix stripped). */
    private static function currentHost(?string $host): string
    {
        if ($host !== null && $host !== '') {
            return $host;
        }
        $request = self::currentRequest();
        if ($request !== null) {
            try {
                return (string) $request->host();
            } catch (Throwable $e) {
            }
        }
        return (string) ($_SERVER['HTTP_HOST'] ?? '');
    }

    private static function isLoopback(string $host): bool
    {
        $h = self::norm($host);
        if (in_array($h, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }
        return (bool) filter_var($h, FILTER_VALIDATE_IP)
            && in_array($h, ['127.0.0.1', '::1', '0.0.0.0'], true);
    }

    /**
     * @param string[] $hosts
     */
    private static function hostMatches(string $host, array $hosts): bool
    {
        $host = self::norm($host);
        if ($host === '') {
            return false;
        }
        foreach ($hosts as $raw) {
            $target = self::norm((string) $raw);
            if ($target === '') {
                continue;
            }
            if (str_starts_with($target, '*.')) {
                $root = substr($target, 2);
                if ($host === $root || str_ends_with($host, '.' . $root)) {
                    return true;
                }
            } elseif ($host === $target || str_ends_with($host, '.' . $target)) {
                return true;
            }
        }
        return false;
    }

    private static function norm(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!str_contains($value, '://')) {
            $value = 'http://' . $value;
        }
        $parts = parse_url($value);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return '';
        }
        $host = rtrim($host, '.');
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        return $host;
    }

    /**
     * Read a pasted access code, verify its structure and signature, then
     * atomically store the decoded record locally. The existing record is
     * left untouched when the submitted value is unrecognized or invalid.
     *
     * @return array{ok:bool,msg:string,hosts:string[],until:int}
     */
    public static function importRecord(string $code): array
    {
        $fail = static function (string $msg): array {
            return ['ok' => false, 'msg' => $msg, 'hosts' => [], 'until' => 0];
        };

        $code = trim($code);
        if ($code === '') {
            return $fail('请填写访问授权码内容。');
        }

        // Accept standard and URL-safe base64; drop line breaks, padding noise and separators.
        $b64 = strtr($code, '-_', '+/');
        $b64 = preg_replace('/[^A-Za-z0-9+\/=]/', '', $b64) ?? '';
        if ($b64 === '') {
            return $fail('授权码格式不正确，请确认完整复制后再粘贴。');
        }
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) < 8) {
            return $fail('授权码格式不正确，请确认完整复制后再粘贴。');
        }

        $rec = self::parseRecord($bin);
        if ($rec === null) {
            return $fail('授权码格式不正确，请确认完整复制后再粘贴。');
        }

        $body = self::assembleBody();
        if ($body === null) {
            return $fail('校验组件未就绪，请联系技术支持。');
        }
        $result = openssl_verify($rec['a'], $rec['b'], $body, OPENSSL_ALGO_SHA256);
        if ($result !== 1) {
            return $fail('授权码校验未通过，可能已损坏或与本站不匹配。');
        }

        $json = $rec['c'];
        $hosts = [];
        foreach ((array) ($json['d'] ?? []) as $d) {
            $hosts[] = (string) $d;
        }
        if (!$hosts) {
            return $fail('授权码中未包含生效域名，请联系服务商重新签发。');
        }
        if ((string) ($json['p'] ?? '') !== self::APP_TAG) {
            return $fail('授权码与当前站点不匹配，请确认签发对象为本系统。');
        }
        $until = (int) ($json['e'] ?? 0);
        if ($until > 0 && time() > $until) {
            return $fail('授权码已超过有效期限，请更新后重新保存。');
        }

        $file = self::dataFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            return $fail('无法创建授权码存储目录，请检查 plugin/toolcms/data 目录权限。');
        }
        $tmp = $dir . '/.' . basename($file) . '.tmp';
        if (@file_put_contents($tmp, $bin) === false) {
            return $fail('授权码写入失败，请检查 plugin/toolcms/data 目录权限。');
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return $fail('授权码保存失败，请检查 plugin/toolcms/data 目录权限。');
        }
        @chmod($file, 0644);

        self::$cache = [];
        self::$meta = ['hosts' => $hosts, 'until' => $until, 'local' => false];
        return ['ok' => true, 'msg' => '授权码已保存，配置已生效。', 'hosts' => $hosts, 'until' => $until];
    }

    /** Local record file path (outside the public web root). */
    public static function dataFile(): string
    {
        return dirname(__DIR__, 2) . '/data/runtime/site.dat';
    }

    /** Last-modified timestamp of the data file; 0 when missing or unreadable. */
    private static function dataMtime(): int
    {
        $mtime = @filemtime(self::dataFile());
        return $mtime === false ? 0 : (int) $mtime;
    }

    /** Byte size of the data file; 0 when missing or unreadable. */
    private static function dataSize(): int
    {
        $size = @filesize(self::dataFile());
        return $size === false ? 0 : (int) $size;
    }

    /**
     * @return array{a:string,b:string,c:array}|null
     */
    private static function readRecord(): ?array
    {
        $bin = @file_get_contents(self::dataFile());
        if ($bin === false) {
            return null;
        }
        return self::parseRecord($bin);
    }

    /**
     * @return array{a:string,b:string,c:array}|null
     */
    private static function parseRecord(string $bin): ?array
    {
        if (strlen($bin) < 8 || substr($bin, 0, 4) !== self::TAG) {
            return null;
        }
        $po = unpack('npl/nsl', substr($bin, 4, 4));
        $nP = (int) ($po['pl'] ?? 0);
        $nS = (int) ($po['sl'] ?? 0);
        if ($nP <= 0 || $nS <= 0 || strlen($bin) < 8 + $nP + $nS) {
            return null;
        }
        $pX = substr($bin, 8, $nP);
        $sX = substr($bin, 8 + $nP, $nS);
        $a = self::decodeXor($pX);
        $b = self::decodeXor($sX);
        $c = json_decode($a, true);
        if (!is_array($c) || !isset($c['d'])) {
            return null;
        }
        return ['a' => $a, 'b' => $b, 'c' => $c];
    }

    private static function decodeXor(string $bin): string
    {
        $out = '';
        $mask = self::MASK;
        $len = strlen($mask);
        for ($i = 0; $i < strlen($bin); $i++) {
            $out .= chr(ord($bin[$i]) ^ ord($mask[$i % $len]));
        }
        return $out;
    }

    private static function assembleBody(): ?string
    {
        $body = self::CHUNK_A . self::CHUNK_B;
        if ($body === '') {
            return null;
        }
        $open = base64_decode('LS0tLS1CRUdJTiBQVUJMSUMgS0VZLS0tLS0=', true);
        $close = base64_decode('LS0tLS1FTkQgUFVCTElDIEtFWS0tLS0t', true);
        return $open . "\n" . chunk_split($body, 64, "\n") . $close . "\n";
    }

    /**
     * Neutral placeholder page used by the optional front middleware and as a
     * last-resort fallback. It intentionally does not reveal the underlying
     * access gate.
     */
    public static function noticeHtml(string $title = '服务暂时不可用', string $text = '系统正在维护或当前访问暂不可用，请稍后再试。'): string
    {
        $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $title . '</title></head>'
            . '<body style="margin:0;background:#f6f6f2;">'
            . '<div style="padding:72px 20px;text-align:center;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'Microsoft YaHei\',sans-serif;">'
            . '<h1 style="font-size:22px;font-weight:600;margin:0 0 12px;color:#1f2329;">' . $title . '</h1>'
            . '<p style="color:#7a7a72;font-size:14px;margin:0;line-height:1.8;">' . $text . '</p>'
            . '</div></body></html>';
    }
}
