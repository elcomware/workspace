<?php

namespace Modules\Integrations\Services\Contracts;

use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;

/** Metadata only. Does not read keys or action URLs and does not enable or invoke checkout. */
final class ConfiguredCheckoutIdentity implements CheckoutConfigurationIdentity
{
    public function forCurrency(string $currency): ?CheckoutContext
    {
        $mode = config('integrations-paydunya.mode');
        if (config('commerce-checkout.provider') !== 'paydunya' || $currency !== 'XOF'
            || config('integrations-paydunya.currency') !== $currency || ! in_array($mode, ['sandbox', 'live'], true)) {
            return null;
        }
        $merchant = config('integrations-paydunya.'.$mode.'.merchant_id');
        if (! is_string($merchant) || preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $merchant) !== 1) {
            return null;
        }

        return new CheckoutContext('paydunya', $merchant, $mode);
    }
}
