<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Sales\BuyerOrderReads;
use App\Models\Organization;
use App\Models\User;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** Retained file-grant metadata; never a current access or settlement assertion. */
final class CommerceBuyerDownloads
{
    public function __construct(private readonly CommerceIntents $intents, private readonly BuyerOrderReads $orders) {}

    /** @return array{downloads:list<array<string,mixed>>,hasMore:bool} */
    public function page(Organization $organization, User $buyer, int $page): array
    {
        $verified = $this->intents->consumedForBuyer($organization, $buyer, $page, true);
        $records = $this->orders->indexedForIntents($organization, $buyer, $verified['intents']);
        if ($records === []) {
            return ['downloads' => [], 'hasMore' => $verified['hasMore']];
        }
        $grants = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)
            ->where('generation', 1)->whereIn('order_id', array_keys($records))->whereIn('fulfilment', [FulfilmentKind::Software->value, FulfilmentKind::Template->value])
            ->get()->keyBy('order_id');
        $downloads = [];
        foreach ($verified['intents'] as $intent) {
            $orderId = $intent->consumedOrderId;
            if ($orderId === null || ! isset($records[$orderId])) {
                continue;
            }
            $projection = $records[$orderId];
            $order = $projection->summary;
            $grant = $grants->get($orderId);
            if (! $grant instanceof CommerceEntitlementGrant || $grant->line_id !== $projection->lineId
                || $grant->intent_id !== $intent->intentId || ! hash_equals($grant->snapshot_digest, $intent->snapshotDigest)
                || $grant->purchase_policy_id !== $intent->purchasePolicyId || $grant->seller_id !== $intent->sellerId
                || $grant->currency !== $intent->currency || $grant->minor_units !== $intent->minorUnits
                || $grant->total !== $intent->total || $grant->fulfilment->value !== $order->fulfilment) {
                continue;
            }
            $release = $grant->delivery['release'] ?? null;
            if (! is_array($release) || ! is_string($release['label'] ?? null) || ! is_int($release['revision'] ?? null)) {
                continue;
            }
            $downloads[] = ['id' => $grant->id, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr,
                'reference' => $order->reference, 'fulfilment' => $order->fulfilment, 'label' => $release['label'], 'revision' => $release['revision'],
                'startsAt' => $grant->starts_at->toISOString(), 'expiresAt' => $grant->expires_at?->toISOString(), 'issuedAt' => $grant->issued_at->toISOString()];
        }

        return ['downloads' => $downloads, 'hasMore' => $verified['hasMore']];
    }
}
