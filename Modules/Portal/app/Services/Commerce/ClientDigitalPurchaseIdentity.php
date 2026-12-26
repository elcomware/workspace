<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use Modules\Portal\Models\CommerceEntitlementGrant;
use stdClass;

/** Historical identity consistency, not a settlement or delivery witness. */
final class ClientDigitalPurchaseIdentity
{
    public static function matchesIntent(AcceptedDigitalOrderSnapshot $accepted, int $organizationId, int $clientId, stdClass $intent): bool
    {
        return $accepted->buyerUserId === $clientId && $accepted->order->organizationId === $organizationId
            && $accepted->order->orderId === (int) $intent->consumed_order_id && $accepted->intentId === $intent->intent_id
            && hash_equals($accepted->snapshotDigest, $intent->snapshot_digest);
    }

    public static function matchesGrant(CommerceEntitlementGrant $grant, AcceptedDigitalOrderSnapshot $accepted): bool
    {
        $order = $accepted->order;

        return $grant->organization_id === $order->organizationId && $grant->buyer_user_id === $accepted->buyerUserId && $grant->order_id === $order->orderId
            && $grant->line_id === $order->lineId && $grant->intent_id === $accepted->intentId && hash_equals($grant->snapshot_digest, $accepted->snapshotDigest)
            && $grant->purchase_policy_id === $order->purchasePolicyId && $grant->account_id === $order->accountId && $grant->seller_id === $order->sellerId
            && $grant->fulfilment->value === $order->fulfilment && $grant->currency === $order->currency && $grant->minor_units === $order->minorUnits
            && $grant->total === $order->total;
    }
}
