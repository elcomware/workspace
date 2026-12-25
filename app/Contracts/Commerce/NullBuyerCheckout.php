<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullBuyerCheckout implements BuyerCheckout
{
    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus
    {
        return null;
    }

    public function start(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus
    {
        return null;
    }

    public function redirect(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutDestination
    {
        return null;
    }

    public function refresh(Organization $organization, User $buyer, int $orderId): bool
    {
        return false;
    }
}
