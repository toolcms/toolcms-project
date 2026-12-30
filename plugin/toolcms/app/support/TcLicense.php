<?php

namespace plugin\toolcms\app\support;

/**
 * License envelope codec (schema TCL/1).
 *
 * The license payload is serialized to canonical JSON, wrapped as a URL-safe
 * envelope and sealed with a SHA-256 content digest:
 *
 *     TCL1.<base64url(canonical JSON)>.<lowercase hex sha256>
 *
 * The helpers cover payload normalization, canonical digests, lifecycle-window
 * evaluation and host/machine binding fingerprints used by the offline
 * licensing flow. The digest detects accidental corruption of the envelope
 * body; it is a content checksum rather than an asymmetric signature.
 *
 * This class is a standalone codec and is not wired into request handling.
 *
 * @package plugin\toolcms\app\support
 */
class TcLicense
{
    public const SCHEME = 'TCL';
    public const VERSION = 1;
    public const DIGEST_ALGO = 'sha256';

    public const STATE_UNKNOWN = 'unknown';
    public const STATE_VALID = 'valid';
    public const STATE_GRACE = 'grace';
    public const STATE_EXPIRED = 'expired';
    public const STATE_REVOKED = 'revoked';

    /** Ordered subject fields emitted by the license issuer. */
    private const SUBJECT_FIELDS = [
        'product', 'app', 'edition', 'subject', 'host', 'machine',
        'issued_at', 'expires_at', 'grace_days', 'features',
    ];

    /**
     * Normalize a decoded license payload into a stable shape.
     * Known subject fields are emitted first; extra issuer fields follow.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function prepareSubject(array $payload): array
    {
        $out = [];
        foreach (self::SUBJECT_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $out[$field] = self::cleanValue($payload[$field]);
            }
        }
        foreach ($payload as $key => $value) {
            if (!in_array($key, self::SUBJECT_FIELDS, true)) {
                $out[$key] = self::cleanValue($value);
            }
        }
        return $out;
    }

    /**
     * Canonical JSON representation used as the digest input.
     * Object keys are sorted recursively (list order is preserved) so the
     * digest is stable without relying on the JSON_SORT_KEYS constant.
     *
     * @param array<string,mixed> $payload
     */
    public static function stableSubject(array $payload): string
    {
        $normalized = self::prepareSubject($payload);
        self::ksortDeep($normalized);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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

    /**
     * SHA-256 digest of a canonical subject array or an already-canonical string.
     *
     * @param array<string,mixed>|string $subject
     */
    public static function subjectDigest(array|string $subject): string
    {
        $canonical = is_array($subject) ? self::stableSubject($subject) : (string) $subject;
        return hash(self::DIGEST_ALGO, $canonical);
    }

    /**
     * Evaluate the license lifecycle window from timestamps.
     *
     * @param int|null $now Injectable clock for deterministic evaluation.
     */
    public static function lifecycle(int $issuedAt, int $expiresAt, int $graceDays = 0, ?int $now = null): string
    {
        $now = $now ?? time();
        if ($expiresAt <= 0 || $issuedAt > $expiresAt) {
            return self::STATE_UNKNOWN;
        }
        if ($now < $issuedAt) {
            return self::STATE_UNKNOWN;
        }
        if ($now <= $expiresAt) {
            return self::STATE_VALID;
        }
        $graceUntil = $expiresAt + max(0, $graceDays) * 86400;
        return $now <= $graceUntil ? self::STATE_GRACE : self::STATE_EXPIRED;
    }

    /**
     * Normalize a host/machine binding pair into a stable fingerprint digest.
     */
    public static function bindingFingerprint(string $host, string $machine = ''): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $machine = strtoupper(trim($machine));
        return self::subjectDigest($host . '|' . $machine);
    }

    /**
     * Seal a payload into the TCL/1 envelope.
     *
     * @param array<string,mixed> $payload
     */
    public static function wrapLicense(array $payload): string
    {
        $canonical = self::stableSubject($payload);
        $body = self::url64Encode($canonical);
        $digest = self::subjectDigest($canonical);
        return self::SCHEME . self::VERSION . '.' . $body . '.' . $digest;
    }

    /**
     * Parse a TCL/1 envelope and verify its content digest segment.
     *
     * @return array{integrity:bool,payload:array<string,mixed>,reason:string}
     */
    public static function unwrapLicense(string $sealed): array
    {
        $parts = explode('.', trim($sealed));
        $prefix = self::SCHEME . self::VERSION;
        if (count($parts) !== 3 || $parts[0] !== $prefix || $parts[1] === '' || $parts[2] === '') {
            return ['integrity' => false, 'payload' => [], 'reason' => 'malformed_envelope'];
        }

        $json = self::url64Decode($parts[1]);
        if ($json === '') {
            return ['integrity' => false, 'payload' => [], 'reason' => 'malformed_body'];
        }

        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            return ['integrity' => false, 'payload' => [], 'reason' => 'malformed_payload'];
        }

        $expected = self::subjectDigest($json);
        if (!hash_equals($expected, $parts[2])) {
            return ['integrity' => false, 'payload' => [], 'reason' => 'digest_mismatch'];
        }

        return ['integrity' => true, 'payload' => $payload, 'reason' => ''];
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private static function cleanValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = self::cleanValue($item);
            }
            return $out;
        }
        return $value;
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
