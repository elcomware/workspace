<?php

namespace Modules\Portal\Services;

use App\Contracts\Sales\BuyerOrderReads;
use App\Contracts\Sales\BuyerOrderSummary;
use App\Models\Organization;
use App\Models\User;

/** The portal owns the current buyer proof, and Sales supplies only matching immutable metadata. */
final class CommerceBuyerOrders
{
    public function __construct(private readonly CommerceIntents $intents, private readonly BuyerOrderReads $orders) {}

    /** @return array{orders:list<BuyerOrderSummary>,hasMore:bool} */
    public function page(Organization $organization, User $buyer, int $page): array
    {
        $verified = $this->intents->consumedForBuyer($organization, $buyer, $page);

        return [
            'orders' => $this->orders->forIntents($organization, $buyer, $verified['intents']),
            'hasMore' => $verified['hasMore'],
        ];
    }
}
