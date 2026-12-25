<?php

namespace Modules\Integrations\Services\Contracts;

use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\NullHostedCheckout;

final class ConfiguredHostedCheckoutResolver implements HostedCheckoutResolver
{
    public function selected(): HostedCheckout
    {
        $provider = config('commerce-checkout.provider');

        return is_string($provider) ? $this->forProvider($provider) : new NullHostedCheckout;
    }

    public function forProvider(string $provider): HostedCheckout
    {
        return match ($provider) {
            'paydunya' => app(PayDunyaHostedCheckout::class),
            default => new NullHostedCheckout,
        };
    }
}
