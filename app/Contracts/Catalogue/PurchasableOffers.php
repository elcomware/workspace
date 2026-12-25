<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPurchasableOffers::class)]
interface PurchasableOffers
{
    /** Current reviewed and eligible fixed-scope request. Null is not a zero price. */
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot;

    /** Transactional eligibility witness; locks the current offer and seller before order mutation. */
    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot;

    /** @return list<PurchaseSnapshot> A bounded selection of currently approved packages. */
    public function options(int $organizationId, string $search, string $on): array;
}
