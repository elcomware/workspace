<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Finance\Models\OrderReceivablePolicy;

/** Stable commercial scope: accepted purchases of the same exact offer publication and fulfilment model. */
final class OrderIncomeScope
{
    public const string LEGACY = 'legacy_service';

    /** Fixed staff requests retain their independent manual finance pathway. */
    public static function supportsAutomatic(AcceptedOrderSnapshot $order): bool
    {
        return $order->origin === 'digital' || ($order->origin === 'training' && $order->fulfilment === 'service');
    }

    public static function trainingPurchaseKey(PurchaseSnapshot $purchase): string
    {
        return hash('sha256', json_encode(['order_income_scope_v1', $purchase->organizationId, $purchase->sellerId, $purchase->currency, $purchase->offerId, $purchase->id, $purchase->publicationHash, 'training', 'service'], JSON_THROW_ON_ERROR));
    }

    public static function key(AcceptedOrderSnapshot $order): string
    {
        return hash('sha256', json_encode(['order_income_scope_v1', $order->organizationId, $order->sellerId, $order->currency, $order->offerId, $order->purchasePolicyId, $order->publicationHash, $order->origin, $order->fulfilment], JSON_THROW_ON_ERROR));
    }

    /** @return array{scope_key:string,scope_source_order_id:int,commercial_offer_id:int,commercial_policy_id:int,commercial_publication_hash:string,commercial_origin:string,commercial_fulfilment:string} */
    public static function fields(AcceptedOrderSnapshot $order): array
    {
        return ['scope_key' => self::key($order), 'scope_source_order_id' => $order->orderId, 'commercial_offer_id' => $order->offerId, 'commercial_policy_id' => $order->purchasePolicyId, 'commercial_publication_hash' => $order->publicationHash, 'commercial_origin' => $order->origin, 'commercial_fulfilment' => $order->fulfilment];
    }

    public static function matches(OrderReceivablePolicy $policy, AcceptedOrderSnapshot $order): bool
    {
        if ($policy->organization_id !== $order->organizationId || $policy->legal_entity_id !== $order->sellerId || $policy->currency !== $order->currency) {
            return false;
        }
        if ($policy->scope_key === self::LEGACY) {
            return $order->origin === 'fixed_request' && $order->fulfilment === 'service' && $policy->scope_source_order_id === null && $policy->commercial_offer_id === null && $policy->commercial_policy_id === null && $policy->commercial_publication_hash === null && $policy->commercial_origin === null && $policy->commercial_fulfilment === null;
        }

        return hash_equals($policy->scope_key, self::key($order)) && $policy->scope_source_order_id !== null && $policy->commercial_offer_id === $order->offerId && $policy->commercial_policy_id === $order->purchasePolicyId && $policy->commercial_publication_hash === $order->publicationHash && $policy->commercial_origin === $order->origin && $policy->commercial_fulfilment === $order->fulfilment;
    }

    /** @return list<int|string|null> */
    public static function evidence(OrderReceivablePolicy $policy): array
    {
        return [$policy->scope_key, $policy->scope_source_order_id, $policy->commercial_offer_id, $policy->commercial_policy_id, $policy->commercial_publication_hash, $policy->commercial_origin, $policy->commercial_fulfilment];
    }
}
