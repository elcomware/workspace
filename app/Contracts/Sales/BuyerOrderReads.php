<?php

namespace App\Contracts\Sales;

use App\Contracts\Commerce\VerifiedCommerceIntent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullBuyerOrderReads::class)]
interface BuyerOrderReads
{
    /**
     * Present at most 25 accepted orders for the current buyer using fresh, consumed Portal identity witnesses.
     * No raw commercial pin, identity fingerprint, or provider reference is returned.
     *
     * @param  list<VerifiedCommerceIntent>  $intents
     * @return list<BuyerOrderSummary>
     */
    public function forIntents(Organization $organization, User $buyer, array $intents): array;
}
