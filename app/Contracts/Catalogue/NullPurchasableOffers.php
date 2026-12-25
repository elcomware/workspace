<?php

namespace App\Contracts\Catalogue;

final class NullPurchasableOffers implements PurchasableOffers
{
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot
    {
        return null;
    }
}
