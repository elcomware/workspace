<?php

namespace App\Contracts\Commerce;

final class NullHostedCheckoutResolver implements HostedCheckoutResolver
{
    public function selected(): HostedCheckout
    {
        return new NullHostedCheckout;
    }

    public function forProvider(string $provider): HostedCheckout
    {
        return new NullHostedCheckout;
    }
}
