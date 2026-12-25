<?php

namespace App\Contracts\Commerce;

/** Buyer-visible current evidence only. No provider identity, URL or internal order ID. */
final readonly class BuyerCheckoutStatus
{
    public function __construct(
        public string $state,
        public ?string $verifiedReceived = null,
        public ?string $remaining = null,
        public bool $canStart = false,
        public bool $canRedirect = false,
        public bool $canRefresh = false,
    ) {}
}
