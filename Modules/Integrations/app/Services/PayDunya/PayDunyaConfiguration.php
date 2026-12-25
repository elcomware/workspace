<?php

namespace Modules\Integrations\Services\PayDunya;

use App\Contracts\Commerce\CheckoutUnavailable;

/** Request-local validated configuration. Never keep credentials in a singleton. */
final readonly class PayDunyaConfiguration
{
    private function __construct(
        public string $mode,
        public string $merchant,
        #[\SensitiveParameter] public string $masterKey,
        #[\SensitiveParameter] public string $privateKey,
        #[\SensitiveParameter] public string $token,
        public string $storeName,
        public string $returnUrl,
        public string $cancelUrl,
        public string $callbackUrl,
    ) {}

    public static function load(?string $pinnedMode = null): self
    {
        $mode = $pinnedMode ?? config('integrations-paydunya.mode');
        $origin = self::origin(config('app.url'));
        $store = config('integrations-paydunya.store_name');
        if (config('integrations-paydunya.enabled') !== true || ! in_array($mode, ['sandbox', 'live'], true) || config('integrations-paydunya.currency') !== 'XOF' || $origin === null || ! is_string($store) || trim($store) === '' || strlen($store) > 180) {
            throw self::unavailable();
        }

        $merchant = config('integrations-paydunya.'.$mode.'.merchant_id');
        if (! is_string($merchant) || preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $merchant) !== 1) {
            throw self::unavailable();
        }
        $master = self::credential(config('integrations-paydunya.'.$mode.'.master_key'));
        $private = self::credential(config('integrations-paydunya.'.$mode.'.private_key'));
        $token = self::credential(config('integrations-paydunya.'.$mode.'.token'));

        return new self(
            $mode, $merchant, $master, $private, $token, $store,
            self::actionUrl(config('integrations-paydunya.return_url'), $origin),
            self::actionUrl(config('integrations-paydunya.cancel_url'), $origin),
            self::actionUrl(config('integrations-paydunya.callback_url'), $origin),
        );
    }

    public function api(): string
    {
        return $this->mode === 'sandbox' ? 'https://app.paydunya.com/sandbox-api/v1/checkout-invoice/' : 'https://app.paydunya.com/api/v1/checkout-invoice/';
    }

    public function hostedUrl(string $token): string
    {
        return ($this->mode === 'sandbox' ? 'https://app.paydunya.com/sandbox-checkout/invoice/' : 'https://app.paydunya.com/checkout/invoice/').$token;
    }

    public function providerMode(): string
    {
        return $this->mode === 'sandbox' ? 'test' : 'live';
    }

    public function acceptsHash(mixed $hash): bool
    {
        return is_string($hash) && strlen($hash) === 128 && hash_equals(hash('sha512', $this->masterKey), $hash);
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return ['PAYDUNYA-MASTER-KEY' => $this->masterKey, 'PAYDUNYA-PRIVATE-KEY' => $this->privateKey, 'PAYDUNYA-TOKEN' => $this->token];
    }

    private static function credential(mixed $value): string
    {
        if (! is_string($value) || preg_match('/\A[!-~]{1,4096}\z/', $value) !== 1) {
            throw self::unavailable();
        }

        return $value;
    }

    private static function origin(mixed $value): ?string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false || str_contains($value, '\\')) {
            return null;
        }
        $parts = parse_url($value);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return 'https://'.strtolower($parts['host']).':'.($parts['port'] ?? 443);
    }

    private static function actionUrl(mixed $value, string $origin): string
    {
        if (! is_string($value) || self::origin($value) !== $origin || preg_match('~\A/[A-Za-z0-9_/-]+\z~', (string) parse_url($value, PHP_URL_PATH)) !== 1 || str_contains((string) parse_url($value, PHP_URL_PATH), '//')) {
            throw self::unavailable();
        }

        return $value;
    }

    private static function unavailable(): CheckoutUnavailable
    {
        return new CheckoutUnavailable('Hosted checkout is not available.');
    }
}
