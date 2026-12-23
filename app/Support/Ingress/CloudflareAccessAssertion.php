<?php

namespace App\Support\Ingress;

use InvalidArgumentException;
use JsonException;
use OpenSSLAsymmetricKey;
use stdClass;

/**
 * Offline, single-application Cloudflare Access assertion verification.
 *
 * This is not authentication, a header reader, a JWKS client or an ingress
 * activation check. A successful assertion does not establish client IP or
 * grant any Workspace identity, membership or record permissions.
 */
final class CloudflareAccessAssertion
{
    private const int MAX_TOKEN_BYTES = 16384;

    private const int MAX_KEYS = 8;

    /** @var array<string, array{key: OpenSSLAsymmetricKey, bytes: int}> */
    private array $keys = [];

    /** @param array<array-key, mixed> $publicKeys Trusted, operator-pinned kid => public PEM map. */
    public function __construct(
        private readonly string $issuer,
        private readonly string $audience,
        array $publicKeys,
        private readonly int $maxLifetimeSeconds = 3600,
    ) {
        if (preg_match('~\Ahttps://[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.cloudflareaccess\.com\z~D', $issuer) !== 1
            || preg_match('~\A[A-Za-z0-9_-]{16,128}\z~D', $audience) !== 1
            || $maxLifetimeSeconds < 60 || $maxLifetimeSeconds > 86400
            || $publicKeys === [] || count($publicKeys) > self::MAX_KEYS
            || ! extension_loaded('openssl')) {
            throw new InvalidArgumentException('Invalid Access verification configuration.');
        }

        foreach ($publicKeys as $kid => $pem) {
            // Do not pass file paths, certificates or private keys to OpenSSL.
            if (! is_string($kid) || ! self::validKid($kid) || ! is_string($pem)
                || strlen($pem) > 8192
                || preg_match('~\A-----BEGIN PUBLIC KEY-----\r?\n[A-Za-z0-9+/=\r\n]+-----END PUBLIC KEY-----\r?\n?\z~D', $pem) !== 1) {
                throw new InvalidArgumentException('Invalid Access verification key.');
            }

            $key = @openssl_pkey_get_public($pem);
            $details = $key === false ? false : openssl_pkey_get_details($key);
            if ($key === false || $details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA
                || $details['bits'] < 2048 || $details['bits'] > 4096) {
                throw new InvalidArgumentException('Invalid Access verification key.');
            }
            $this->keys[$kid] = ['key' => $key, 'bytes' => intdiv($details['bits'] + 7, 8)];
        }
    }

    public function verifies(string $assertion, int $now): bool
    {
        if ($now < 0 || strlen($assertion) > self::MAX_TOKEN_BYTES) {
            return false;
        }

        $parts = explode('.', $assertion, 4);
        if (count($parts) !== 3) {
            return false;
        }

        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;
        $headerJson = self::decodeSegment($encodedHeader);
        $claimsJson = self::decodeSegment($encodedClaims);
        $signature = self::decodeSegment($encodedSignature);
        if ($headerJson === null || strlen($headerJson) > 1024
            || $claimsJson === null || strlen($claimsJson) > 12288 || $signature === null) {
            return false;
        }

        $header = self::decodeObject($headerJson);
        if ($header === null || array_diff(array_keys($header), ['alg', 'kid', 'typ']) !== []
            || ($header['alg'] ?? null) !== 'RS256'
            || (array_key_exists('typ', $header) && $header['typ'] !== 'JWT')
            || ! is_string($header['kid'] ?? null) || ! self::validKid($header['kid'])) {
            return false;
        }

        $key = $this->keys[$header['kid']] ?? null;
        if ($key === null || strlen($signature) !== $key['bytes']
            || openssl_verify($encodedHeader.'.'.$encodedClaims, $signature, $key['key'], OPENSSL_ALGO_SHA256) !== 1) {
            return false;
        }

        // Claims are considered only after signature verification. No caller
        // receives decoded claims or an identity derived from the assertion.
        $claims = self::decodeObject($claimsJson);
        // Only an application assertion may pass; organization assertions
        // do not establish access to the pinned staging application.
        if ($claims === null || ($claims['iss'] ?? null) !== $this->issuer || ($claims['type'] ?? null) !== 'app') {
            return false;
        }

        // The staging Access application has exactly one pinned audience.
        // Both JWT-defined single-audience encodings are accepted; additional
        // audiences are deliberately denied rather than silently broadened.
        $aud = $claims['aud'] ?? null;
        if ($aud !== $this->audience && $aud !== [$this->audience]) {
            return false;
        }

        $issued = $claims['iat'] ?? null;
        $expires = $claims['exp'] ?? null;
        if (! is_int($issued) || ! is_int($expires) || $issued < 0 || $issued > $now
            || $expires <= $now || $expires <= $issued || $expires - $issued > $this->maxLifetimeSeconds) {
            return false;
        }

        // JWT nbf is optional. If present it must be an integer and already
        // valid. There is intentionally no expiry or not-before grace period.
        if (array_key_exists('nbf', $claims)) {
            $notBefore = $claims['nbf'];
            if (! is_int($notBefore) || $notBefore < 0 || $notBefore > $now || $notBefore >= $expires) {
                return false;
            }
        }

        return true;
    }

    private static function validKid(string $kid): bool
    {
        return preg_match('~\A[A-Za-z0-9_-]{1,128}\z~D', $kid) === 1;
    }

    private static function decodeSegment(string $segment): ?string
    {
        if (preg_match('~\A[A-Za-z0-9_-]+\z~D', $segment) !== 1) {
            return null;
        }

        $bytes = base64_decode(strtr($segment, '-_', '+/'), true);
        if ($bytes === false || rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') !== $segment) {
            return null;
        }

        return $bytes;
    }

    /**
     * PHP's JSON decoder accepts duplicate keys. Reject repeated decoded member
     * names on the top-level object so no security-bearing claim is ambiguous.
     * Nested data is never interpreted or returned by this verifier.
     *
     * @return array<array-key, mixed>|null
     */
    private static function decodeObject(string $json): ?array
    {
        try {
            $decoded = json_decode($json, false, 16, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (! $decoded instanceof stdClass) {
                return null;
            }

            $seen = [];
            $depth = 0;
            $length = strlen($json);
            for ($i = 0; $i < $length; $i++) {
                $char = $json[$i];
                if ($char === '{' || $char === '[') {
                    $depth++;
                } elseif ($char === '}' || $char === ']') {
                    $depth--;
                } elseif ($char === '"') {
                    $start = $i++;
                    while ($i < $length && $json[$i] !== '"') {
                        if ($json[$i] === '\\') {
                            $i++;
                        }
                        $i++;
                    }

                    if ($depth !== 1) {
                        continue;
                    }
                    $after = $i + 1;
                    while ($after < $length && str_contains(" \t\r\n", $json[$after])) {
                        $after++;
                    }
                    if ($after < $length && $json[$after] === ':') {
                        $name = json_decode(substr($json, $start, $i - $start + 1), false, 2, JSON_THROW_ON_ERROR);
                        if (! is_string($name) || isset($seen[$name])) {
                            return null;
                        }
                        $seen[$name] = true;
                    }
                }
            }

            return get_object_vars($decoded);
        } catch (JsonException) {
            return null;
        }
    }
}
