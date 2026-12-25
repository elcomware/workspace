<?php

namespace App\Contracts\Commerce;

final class NullCheckoutConfigurationIdentity implements CheckoutConfigurationIdentity
{
    public function forCurrency(string $currency): ?CheckoutContext
    {
        return null;
    }
}
