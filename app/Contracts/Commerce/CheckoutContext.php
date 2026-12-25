<?php

namespace App\Contracts\Commerce;

/** The exact merchant/provider/mode selection to persist before a create request. */
final readonly class CheckoutContext
{
    public function __construct(public string $provider, public string $merchant, public string $mode) {}
}
