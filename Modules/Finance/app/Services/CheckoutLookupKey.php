<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutIdentity;
use LogicException;

/** Request-local validated lookup capability. Never store, return or log its key. */
final readonly class CheckoutLookupKey
{
    private function __construct(#[\SensitiveParameter] private string $key) {}

    public static function configured(): ?self
    {
        $configured = config('finance-hosted-checkout.lookup_key');
        if (! is_string($configured) || strlen($configured) !== 51 || ! str_starts_with($configured, 'base64:')) {
            return null;
        }
        $encoded = substr($configured, 7);
        $key = base64_decode($encoded, true);
        // Encoding and length can be verified here; the operator must generate this with a CSPRNG.
        if ($key === false || strlen($key) !== 32 || base64_encode($key) !== $encoded || $key === str_repeat($key[0], 32)) {
            return null;
        }

        return new self($key);
    }

    public function witness(): string
    {
        return hash_hmac('sha256', 'workspace:hosted-checkout:lookup-key-witness:v1', $this->key);
    }

    public function digest(#[\SensitiveParameter] CheckoutIdentity $identity): ?string
    {
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $identity->provider) !== 1
            || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $identity->merchant) !== 1
            || preg_match('/\A[A-Za-z0-9_-]{1,32}\z/', $identity->mode) !== 1
            || preg_match('/\A[!-~]{1,512}\z/', $identity->externalReference) !== 1) {
            return null;
        }
        $scope = json_encode([$identity->provider, $identity->merchant, $identity->mode, $identity->externalReference], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', "workspace:hosted-checkout:identity:v1\0".$scope, $this->key);
    }

    /** Stable opaque provider-scoped capture identity; pin the result on the immutable observation. */
    public function captureDigest(#[\SensitiveParameter] CheckoutIdentity $identity, string $kind, #[\SensitiveParameter] ?string $captureReference): ?string
    {
        if ($this->digest($identity) === null) {
            return null;
        }
        $source = match ($kind) {
            'session_full_capture' => $captureReference === null ? $identity->externalReference : null,
            'provider_capture_reference' => $captureReference,
            default => null,
        };
        if ($source === null || preg_match('/\A[!-~]{1,512}\z/', $source) !== 1) {
            return null;
        }
        $scope = json_encode([$identity->provider, $identity->merchant, $identity->mode, $kind, $source], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', "workspace:hosted-checkout:capture:v1\0".$scope, $this->key);
    }

    /** Keyed binding prevents an encrypted hosted URL being transposed between sessions. */
    public function urlBinding(#[\SensitiveParameter] CheckoutIdentity $identity, #[\SensitiveParameter] string $url): ?string
    {
        $identityDigest = $this->digest($identity);
        if ($identityDigest === null || $url === '' || strlen($url) > 4096) {
            return null;
        }

        return hash_hmac('sha256', "workspace:hosted-checkout:browser-destination:v1\0".$identityDigest."\0".$url, $this->key);
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Lookup key capability cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Lookup key capability cannot be serialized.');
    }

    /** @return array{configured:bool} */
    public function __debugInfo(): array
    {
        return ['configured' => true];
    }
}
