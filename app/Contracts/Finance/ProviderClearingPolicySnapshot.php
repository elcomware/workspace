<?php

namespace App\Contracts\Finance;

use App\Contracts\Commerce\CheckoutContext;

/** Accounting configuration only, not proof of capture, payout or entitlement. */
final readonly class ProviderClearingPolicySnapshot
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $sellerId,
        public CheckoutContext $context,
        public string $currency,
        public int $version,
        public int $clearingAccountId,
        public int $receivableAccountId,
        public int $approvalId,
        public string $effectiveFrom,
        public ?string $effectiveTo,
    ) {}
}
