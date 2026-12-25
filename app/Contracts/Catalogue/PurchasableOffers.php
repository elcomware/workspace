<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPurchasableOffers::class)]
interface PurchasableOffers
{
    /** Current reviewed and eligible fixed-scope request. Null is not a zero price. */
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot;
}
