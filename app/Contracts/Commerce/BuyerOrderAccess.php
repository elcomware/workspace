<?php

namespace App\Contracts\Commerce;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullBuyerOrderAccess::class)]
interface BuyerOrderAccess
{
    /** Revalidate the authenticated buyer's order-specific identity; caller must separately check payment and entitlement. */
    public function find(User $buyer, int $organizationId, int $orderId): ?VerifiedBuyerOrder;

    /** Caller-owned PostgreSQL transaction; lock current exact origin-aware checkout buyer proof. Null is unavailable. */
    public function lockForCheckout(User $buyer, int $organizationId, int $orderId): ?CheckoutBuyerWitness;
}
