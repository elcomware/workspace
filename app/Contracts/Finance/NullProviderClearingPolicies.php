<?php

namespace App\Contracts\Finance;

use App\Contracts\Commerce\CheckoutContext;

final class NullProviderClearingPolicies implements ProviderClearingPolicies
{
    public function find(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot
    {
        return null;
    }

    public function lock(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot
    {
        return null;
    }
}
