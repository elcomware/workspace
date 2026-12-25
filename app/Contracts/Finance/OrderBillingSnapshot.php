<?php

namespace App\Contracts\Finance;

/** Verified billing projection, not a payment instruction or entitlement. */
final readonly class OrderBillingSnapshot
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $invoiceId,
        public int $accountId,
        public int $sellerId,
        public string $currency,
        public int $minorUnits,
        public string $total,
        public string $verifiedReceived,
        public string $remaining,
        public string $state,
    ) {}
}
