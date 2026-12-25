<?php

namespace Modules\Sales\Services;

use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

final class AcceptedOrderFacts
{
    public static function snapshot(SalesOrder $order, SalesOrderLine $line): ?AcceptedOrderSnapshot
    {
        if ($order->status !== 'accepted' || $order->accepted_at === null || $order->buyer_accepted_on === null
            || $line->organization_id !== $order->organization_id || $line->sales_order_id !== $order->id
            || $line->origin !== $order->origin) {
            return null;
        }
        $organizationId = $order->organization_id;

        return new AcceptedOrderSnapshot(
            $organizationId, $order->id, $line->id, $order->reference, $order->account_id, $order->seller_id, $line->purchase_policy_id,
            $line->offer_id, $line->offer_code, $line->publication_hash, $line->fulfilment, $order->currency, $order->minor_units,
            $line->net, $line->tax_rate, $line->tax, $line->total, $line->tax_policy, $line->title_en, $line->title_fr,
            $line->scope_en, $line->scope_fr, $line->terms_version, $line->terms_en, $line->terms_fr,
            $order->accepted_at->toIso8601String(), $order->buyer_accepted_on->toDateString(), $order->origin,
        );
    }
}
