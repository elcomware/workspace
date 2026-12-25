<?php

namespace App\Contracts\Catalogue;

final class NullTrainingPurchasePolicies implements TrainingPurchasePolicies
{
    public function options(int $organizationId, string $search, string $on): array
    {
        return [];
    }

    public function lock(int $organizationId, string $code, string $currency, string $on): ?PurchaseSnapshot
    {
        return null;
    }
}
