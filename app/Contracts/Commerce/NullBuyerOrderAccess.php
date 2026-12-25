<?php

namespace App\Contracts\Commerce;

use App\Models\User;

final class NullBuyerOrderAccess implements BuyerOrderAccess
{
    public function find(User $buyer, int $organizationId, int $orderId): ?VerifiedBuyerOrder
    {
        return null;
    }

    public function lockForCheckout(User $buyer, int $organizationId, int $orderId): ?CheckoutBuyerWitness
    {
        return null;
    }
}
