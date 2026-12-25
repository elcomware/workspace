<?php

namespace App\Contracts\Sales;

use App\Models\Organization;
use App\Models\User;

final class NullBuyerOrderReads implements BuyerOrderReads
{
    public function forIntents(Organization $organization, User $buyer, array $intents): array
    {
        return [];
    }

    public function indexedForIntents(Organization $organization, User $buyer, array $intents): array
    {
        return [];
    }
}
