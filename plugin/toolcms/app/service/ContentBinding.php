<?php

namespace plugin\toolcms\app\service;

/**
 * 内容级主题 / 域名绑定
 *
 * - theme：模板名（当前主题内的 list-special.php / article-special.php 等），
 *          也可以直接填已安装主题目录名，整页切换到该主题。
 * - domain：内容对外域名或完整 URL。只影响该内容的链接与 canonical，
 *           不改变实际路由，原路径仍可访问，避免域名未解析时内容打不开。
 */
class ContentBinding
{
    /**
     * 规范化模板 / 主题名
     *
     * 保存时去掉 .php 后缀和多余斜杠；包含 .. 等越界片段直接丢弃，
     * 前台选择模板时还会按真实文件是否存在做二次校验。
     */
    public static function theme($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $value = str_replace('\\', '/', $value);
        $value = (string) preg_replace('/\.(blade\.php|php)$/i', '', $value);
        $value = trim($value, '/');
        if ($value === '' || strpos($value, '..') !== false) {
            return '';
        }
        if (!preg_match('#^[A-Za-z0-9_\-./]+$#', $value)) {
            return '';
        }
        return mb_substr($value, 0, 120);
    }

    /**
     * 规范化绑定域名
     *
     * 允许：example.com、www.example.com、example.com/sub、//example.com、
     *      https://example.com、https://example.com/landing、/local-path
     * 不允许 javascript:、data: 等非 HTTP 协议与空白字符。
     */
    public static function domain($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/[\s<>"\']/u', $value) || strpos($value, '..') !== false) {
            return '';
        }
        if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $value, $match)) {
            $scheme = strtolower($match[1]);
            if (!in_array($scheme, ['http', 'https'], true) && strpos($value, '//') !== 0) {
                return '';
            }
        }
        return mb_substr($value, 0, 255);
    }

    /**
     * 是否有绑定域名
     */
    public static function hasDomain($value): bool
    {
        return trim((string) $value) !== '';
    }

    /**
     * 取绑定域名的站点根地址（scheme://host[:port]）
     *
     * 用于栏目域名向子文章继承：栏目自己可以绑定到某个完整 URL，
     * 但文章仍需各自不同的路径，只继承域名，不继承栏目 URL 的路径。
     */
    public static function origin($domain): string
    {
        $domain = trim((string) $domain);
        if ($domain === '' || strpos($domain, '/') === 0) {
            return '';
        }
        if (strpos($domain, '//') === 0) {
            $domain = self::scheme() . ':' . $domain;
        } elseif (!preg_match('#^https?://#i', $domain)) {
            $domain = self::scheme() . '://' . ltrim($domain, '/');
        }
        $parts = parse_url($domain);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $origin = strtolower((string) ($parts['scheme'] ?? self::scheme())) . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }
        return $origin;
    }

    /**
     * 把站内路径拼到内容绑定的域名 / URL 上
     *
     * @param string $domain 后台填写的域名或 URL
     * @param string $path 已按站点设置生成好的站内路径（可含 /app/toolcms）
     * @return string 绑定为空时原样返回站内路径
     */
    public static function url($domain, string $path): string
    {
        $domain = trim((string) $domain);
        if ($domain === '') {
            return $path;
        }

        $scheme = self::scheme();
        if (strpos($domain, '//') === 0) {
            $domain = $scheme . ':' . $domain;
        } elseif (!preg_match('#^https?://#i', $domain)) {
            if (strpos($domain, '/') === 0) {
                // 纯路径：视为该内容的固定前台路径
                return $domain;
            }
            $domain = $scheme . '://' . ltrim($domain, '/');
        }

        $parts = parse_url($domain);
        if (!is_array($parts) || empty($parts['host'])) {
            return $path;
        }

        $base = strtolower((string) ($parts['scheme'] ?? $scheme)) . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $base .= ':' . (int) $parts['port'];
        }

        $boundPath = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#' . $parts['fragment'] : '';

        // 只填域名（或域名+斜杠）时，保留内容原本的站内路径
        if ($boundPath === '' || $boundPath === '/') {
            return $base . '/' . ltrim($path, '/') . $query . $fragment;
        }

        // 填了完整 URL 路径时，按用户填写的地址作为该内容的固定外部地址
        return $base . $boundPath . $query . $fragment;
    }

    /**
     * 当前请求协议；命令行与后台脚本回退到 http
     */
    public static function scheme(): string
    {
        if (!function_exists('request')) {
            return 'http';
        }
        try {
            $header = (string) request()->header('x-forwarded-proto', '');
            $scheme = strtolower(trim(explode(',', $header)[0]));
            if ($scheme === '') {
                $scheme = (string) request()->scheme();
            }
            return in_array($scheme, ['http', 'https'], true) ? $scheme : 'http';
        } catch (\Throwable $e) {
            return 'http';
        }
    }
}
