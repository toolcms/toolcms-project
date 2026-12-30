<?php

namespace plugin\toolcms\app\support;

/**
 * Activation lease envelope helpers (schema TCA/1).
 *
 * Builds and parses the short-lived activation lease envelope exchanged with
 * the activation service and the local runtime, and normalizes scope and
 * bearer shapes used on authenticated requests.
 *
 *     TCA1.<base64url(claims JSON)>.<lowercase hex sha256>
 *
 * This is a self-contained codec: it only produces and verifies the envelope
 * content digest. It does not perform asymmetric signature verification, read
 * any credential file, or participate in request gating.
 *
 * @package plugin\toolcms\app\support
 */
class TcAuth
{
    public const SCHEME = 'TCA';
    public const VERSION = 1;
    public const DIGEST_ALGO = 'sha256';

    public const STATE_ACTIVE = 'active';
    public const STATE_PENDING = 'pending';
    public const STATE_EXPIRED = 'expired';
    public const STATE_REVOKED = 'revoked';
    public const STATE_UNKNOWN = 'unknown';

    public const DEFAULT_LEASE_TTL = 2592000; // 30 days
    public const SCOPE_SEPARATOR = ' ';

    /**
     * Normalize a scope list: trim, drop empty values, de-duplicate and sort.
     *
     * @param array<int|string,mixed> $scopes
     * @return list<string>
     */
    public static function canonicalScopes(array $scopes): array
    {
        $out = [];
        foreach ($scopes as $scope) {
            $scope = trim((string) $scope);
            if ($scope !== '') {
                $out[$scope] = $scope;
            }
        }
        $out = array_values($out);
        sort($out, SORT_STRING);
        return $out;
    }

    /** Join normalized scopes into the canonical space-separated header value. */
    public static function joinScopes(array $scopes): string
    {
        return implode(self::SCOPE_SEPARATOR, self::canonicalScopes($scopes));
    }

    /**
     * Build a deterministic activation lease envelope for a subject.
     * The nonce is derived from the subject and issue time so output is stable
     * for a given clock; the trailing segment is a content checksum.
     *
     * @param array<string,mixed> $extra
     */
    public static function issueLease(
        string $subject,
        int $ttl = self::DEFAULT_LEASE_TTL,
        ?int $now = null,
        array $extra = []
    ): string {
        $now = $now ?? time();
        $ttl = max(60, $ttl);
        $nonce = substr(hash(self::DIGEST_ALGO, $subject . '|' . $now . '|' . $ttl), 0, 16);

        $claims = array_merge([
            'sub' => $subject,
            'iat' => $now,
            'exp' => $now + $ttl,
            'nonce' => $nonce,
            'scopes' => [],
        ], $extra);

        $canonical = self::stableJson($claims);
        $body = self::url64Encode($canonical);
        $digest = self::digestClaims($canonical);

        return self::SCHEME . self::VERSION . '.' . $body . '.' . $digest;
    }

    /**
     * Parse a TCA/1 lease envelope and verify its content digest segment.
     *
     * @return array{integrity:bool,claims:array<string,mixed>,reason:string}
     */
    public static function openLease(string $token): array
    {
        $parts = explode('.', trim($token));
        $prefix = self::SCHEME . self::VERSION;
        if (count($parts) !== 3 || $parts[0] !== $prefix || $parts[1] === '' || $parts[2] === '') {
            return ['integrity' => false, 'claims' => [], 'reason' => 'malformed_token'];
        }

        $json = self::url64Decode($parts[1]);
        if ($json === '') {
            return ['integrity' => false, 'claims' => [], 'reason' => 'malformed_body'];
        }

        $claims = json_decode($json, true);
        if (!is_array($claims)) {
            return ['integrity' => false, 'claims' => [], 'reason' => 'malformed_claims'];
        }

        if (!hash_equals(self::digestClaims($json), $parts[2])) {
            return ['integrity' => false, 'claims' => [], 'reason' => 'digest_mismatch'];
        }

        return ['integrity' => true, 'claims' => $claims, 'reason' => ''];
    }

    /**
     * Evaluate lease state from issue time and TTL.
     *
     * @param int|null $now Injectable clock for deterministic evaluation.
     */
    public static function leaseStatus(int $issuedAt, int $ttl, ?int $now = null): string
    {
        $now = $now ?? time();
        if ($issuedAt <= 0 || $ttl <= 0) {
            return self::STATE_UNKNOWN;
        }
        $expiresAt = $issuedAt + $ttl;
        if ($now < $issuedAt) {
            return self::STATE_PENDING;
        }
        return $now <= $expiresAt ? self::STATE_ACTIVE : self::STATE_EXPIRED;
    }

    /**
     * Canonical JSON of a claims array or an already-canonical JSON string.
     *
     * @param array<string,mixed>|string $claims
     */
    public static function digestClaims(array|string $claims): string
    {
        $canonical = is_array($claims) ? self::stableJson($claims) : (string) $claims;
        return hash(self::DIGEST_ALGO, $canonical);
    }

    /**
     * Split an Authorization header value into scheme and token.
     * Pure string handling; the caller supplies the header value.
     *
     * @return array{well_formed:bool,scheme:string,token:string}
     */
    public static function splitBearer(string $headerValue): array
    {
        $headerValue = trim($headerValue);
        if ($headerValue === '') {
            return ['well_formed' => false, 'scheme' => '', 'token' => ''];
        }

        $space = strpos($headerValue, ' ');
        if ($space === false) {
            return ['well_formed' => false, 'scheme' => '', 'token' => $headerValue];
        }

        $scheme = substr($headerValue, 0, $space);
        $token = trim(substr($headerValue, $space + 1));
        $wellFormed = strcasecmp($scheme, 'Bearer') === 0 && $token !== '';

        return ['well_formed' => $wellFormed, 'scheme' => $scheme, 'token' => $token];
    }

    /**
     * @param array<string,mixed> $claims
     */
    private static function stableJson(array $claims): string
    {
        self::ksortDeep($claims);
        $json = json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '' : $json;
    }

    /**
     * Recursively sort associative arrays by key while preserving list order.
     *
     * @param array<mixed> $array
     */
    private static function ksortDeep(array &$array): void
    {
        if (!array_is_list($array)) {
            ksort($array, SORT_STRING);
        }
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                self::ksortDeep($array[$key]);
            }
        }
    }

    private static function url64Encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function url64Decode(string $encoded): string
    {
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
