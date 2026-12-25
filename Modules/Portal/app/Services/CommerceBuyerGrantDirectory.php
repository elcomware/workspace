<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\VerifiedCommerceIntent;
use App\Contracts\Sales\BuyerOrderReads;
use App\Models\Organization;
use App\Models\User;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** One bounded current-identity, exact accepted-order and immutable-grant read for buyer workspaces. */
final class CommerceBuyerGrantDirectory
{
    public function __construct(private readonly CommerceIntents $intents, private readonly BuyerOrderReads $orders) {}

    /**
     * @param  list<FulfilmentKind>  $kinds
     * @return array{records:list<CommerceBuyerGrantRecord>,hasMore:bool}
     */
    public function page(Organization $organization, User $buyer, int $page, array $kinds): array
    {
        if ($kinds === []) {
            return ['records' => [], 'hasMore' => false];
        }
        $verified = $this->intents->consumedForBuyer($organization, $buyer, $page, $kinds);

        return ['records' => $this->records($organization, $buyer, $verified['intents'], $kinds), 'hasMore' => $verified['hasMore']];
    }

    /** @param list<int> $orderIds
     * @return list<CommerceBuyerGrantRecord>
     */
    public function forOrders(Organization $organization, User $buyer, array $orderIds, FulfilmentKind $kind): array
    {
        return $this->records($organization, $buyer, $this->intents->consumedForOrders($organization, $buyer, $orderIds), [$kind]);
    }

    /** @param list<VerifiedCommerceIntent> $intents
     * @param  list<FulfilmentKind>  $kinds
     * @return list<CommerceBuyerGrantRecord>
     */
    private function records(Organization $organization, User $buyer, array $intents, array $kinds): array
    {
        $orders = $this->orders->indexedForIntents($organization, $buyer, $intents);
        if ($orders === []) {
            return [];
        }
        $grants = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)
            ->where('generation', 1)->whereIn('order_id', array_keys($orders))
            ->whereIn('fulfilment', array_map(static fn (FulfilmentKind $kind): string => $kind->value, $kinds))
            ->get()->keyBy('order_id');
        $records = [];
        foreach ($intents as $intent) {
            $orderId = $intent->consumedOrderId;
            if ($orderId === null || ! isset($orders[$orderId])) {
                continue;
            }
            $projection = $orders[$orderId];
            $order = $projection->summary;
            $grant = $grants->get($orderId);
            if (! $grant instanceof CommerceEntitlementGrant || $grant->line_id !== $projection->lineId
                || $grant->intent_id !== $intent->intentId || ! hash_equals($grant->snapshot_digest, $intent->snapshotDigest)
                || $grant->purchase_policy_id !== $intent->purchasePolicyId || $grant->seller_id !== $intent->sellerId
                || $grant->currency !== $intent->currency || $grant->minor_units !== $intent->minorUnits
                || $grant->total !== $intent->total || $grant->fulfilment->value !== $order->fulfilment) {
                continue;
            }
            $records[] = new CommerceBuyerGrantRecord($order, $grant);
        }

        return $records;
    }
}
