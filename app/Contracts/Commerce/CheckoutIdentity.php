<?php

namespace App\Contracts\Commerce;

/** Persist all four values on the attempt. Never resolve old attempts by today's default provider. */
final readonly class CheckoutIdentity
{
    public function __construct(
        public string $provider,
        public string $merchant,
        public string $mode,
        #[\SensitiveParameter] public string $externalReference,
    ) {}
}
