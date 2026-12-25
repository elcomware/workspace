<?php

namespace Modules\Portal\Services;

use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Sales\BuyerOrderReads;
use App\Contracts\Sales\BuyerOrderSummary;
use App\Models\Organization;
use App\Models\User;

/** The portal owns the current buyer proof, and Sales supplies only matching immutable metadata. */
final class CommerceBuyerOrders
{
    public function __construct(private readonly CommerceIntents $intents, private readonly BuyerOrderReads $orders, private readonly VerifiedTrainingCheckoutConsents $training) {}

    /** @return array{orders:list<BuyerOrderSummary>,hasMore:bool} */
    public function page(Organization $organization, User $buyer, int $page): array
    {
        $candidates = $this->orders->pageCandidates($organization, $buyer, $page);
        $ids = $candidates['ids'];
        if ($ids === []) {
            return ['orders' => [], 'hasMore' => false];
        }
        $digital = $this->orders->indexedForIntents($organization, $buyer, $this->intents->consumedForOrders($organization, $buyer, $ids));
        $training = $this->orders->indexedForTraining($organization, $buyer, $this->training->consumedForOrders($organization, $buyer, $ids));
        $projections = $digital + $training;
        $orders = [];
        foreach ($ids as $id) {
            if (isset($projections[$id])) {
                $orders[] = $projections[$id]->summary;
            }
        }

        return ['orders' => $orders, 'hasMore' => $candidates['hasMore']];
    }
}
