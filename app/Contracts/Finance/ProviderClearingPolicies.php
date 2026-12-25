<?php

namespace App\Contracts\Finance;

use App\Contracts\Commerce\CheckoutContext;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullProviderClearingPolicies::class)]
interface ProviderClearingPolicies
{
    /** Exact current independently approved seller/provider accounting policy. Null means capture must not proceed. */
    public function find(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot;

    /** Caller-owned transaction holds seller, policy and ledger mapping through commit. */
    public function lock(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot;
}
