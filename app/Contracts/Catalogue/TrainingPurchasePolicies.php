<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingPurchasePolicies::class)]
interface TrainingPurchasePolicies
{
    /** @return list<PurchaseSnapshot> */
    public function options(int $organizationId, string $search, string $on): array;

    /** Current reviewed fixed training purchase, not merely the public category. Caller owns the transaction. */
    public function lock(int $organizationId, string $code, string $currency, string $on): ?PurchaseSnapshot;
}
