<?php

namespace plugin\toolcms\app\service;

/**
 * Content-level theme / domain binding.
 *
 * - theme: template name (list-special.php / article-special.php etc. within the current theme),
 *          or directly an installed theme directory name to switch the whole page to that theme.
 * - domain: the content's public domain or full URL. Affects only this content's links and canonical,
 *           not the actual routing; the original path stays accessible, so content remains reachable before the domain resolves.
 */
class ContentBinding
{
    /**
     * Normalize a template / theme name.
     *
     * On save, strip the .php suffix and redundant slashes; any traversal segment such as .. is discarded outright,
     * and when the front end selects a template it performs a second check against the real file's existence.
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
     * Normalize a bound domain.
     *
     * Allowed: example.com, www.example.com, example.com/sub, //example.com,
     *      https://example.com, https://example.com/landing, /local-path
     * Not allowed: non-HTTP schemes such as javascript: and data:, and whitespace characters.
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
     * Whether a domain is bound.
     */
    public static function hasDomain($value): bool
    {
        return trim((string) $value) !== '';
    }

    /**
     * Get the site root URL of the bound domain (scheme://host[:port]).
     *
     * Used for inheriting a category domain onto child articles: a category itself may bind to a full URL,
     * but articles still need distinct paths, so only the domain is inherited, not the path of the category URL.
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
     * Prepend the content-bound domain / URL to an in-site path.
     *
     * @param string $domain Domain or URL entered in the admin.
     * @param string $path In-site path already generated from site settings (may contain /app/toolcms).
     * @return string Returns the in-site path unchanged when the binding is empty.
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
                // Pure path: treated as the fixed front-end path of this content.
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

        // When only a domain (or domain plus slash) is filled in, keep the content's original in-site path.
        if ($boundPath === '' || $boundPath === '/') {
            return $base . '/' . ltrim($path, '/') . $query . $fragment;
        }

        // When a full URL path is filled in, use the entered address as the fixed external URL of this content.
        return $base . $boundPath . $query . $fragment;
    }

    /**
     * Current request scheme; CLI and admin scripts fall back to http.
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
