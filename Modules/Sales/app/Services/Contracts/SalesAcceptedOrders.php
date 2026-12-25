<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

final class SalesAcceptedOrders implements AcceptedOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedOrderSnapshot
    {
        $order = SalesOrder::query()->where('organization_id', $organizationId)->where('status', 'accepted')
            ->with('line')->find($orderId);
        if ($order === null || $order->accepted_at === null || $order->buyer_accepted_on === null
            || ! $order->line instanceof SalesOrderLine) {
            return null;
        }
        $line = $order->line;

        return new AcceptedOrderSnapshot(
            $organizationId, $order->id, $line->id, $order->reference, $order->account_id, $order->seller_id, $line->purchase_policy_id,
            $line->offer_id, $line->offer_code, $line->publication_hash, $line->fulfilment, $order->currency, $order->minor_units,
            $line->net, $line->tax_rate, $line->tax, $line->total, $line->tax_policy, $line->title_en, $line->title_fr,
            $line->scope_en, $line->scope_fr, $line->terms_version, $line->terms_en, $line->terms_fr,
            $order->accepted_at->toIso8601String(), $order->buyer_accepted_on->toDateString(),
        );
    }
}
