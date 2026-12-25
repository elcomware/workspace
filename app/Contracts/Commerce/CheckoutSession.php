<?php

namespace App\Contracts\Commerce;

/** Created provider session only. This never means payment has been received. */
final readonly class CheckoutSession
{
    public function __construct(public CheckoutIdentity $identity, #[\SensitiveParameter] public string $url) {}
}
