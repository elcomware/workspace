<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

/** Non-operational current configuration identity, independent of transport availability. Never a payment capability. */
#[Bind(NullCheckoutConfigurationIdentity::class)]
interface CheckoutConfigurationIdentity
{
    public function forCurrency(string $currency): ?CheckoutContext;
}
