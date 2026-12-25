<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Contracts\Sales\AcceptedTrainingOrderSnapshot;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\AcceptedOrderFacts;

final class SalesAcceptedTrainingOrders implements AcceptedTrainingOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedTrainingOrderSnapshot
    {
        $order = SalesOrder::query()->where('organization_id', $organizationId)->where('origin', 'training')->where('status', 'accepted')->with(['line', 'commerceBuyer'])->find($orderId);
        if ($order === null || ! $order->line instanceof SalesOrderLine || ! $order->commerceBuyer instanceof SalesCommerceBuyer
            || $order->commerceBuyer->user_id === null || $order->commerceBuyer->organization_id !== $organizationId || $order->commerceBuyer->account_id !== $order->account_id || $order->buyer_email_fingerprint === null
            || $order->line->fulfilment !== 'service' || $order->line->digital_delivery !== null || $order->acceptance_reference !== $order->request_id
            || preg_match('/\A[a-f0-9]{64}\z/', $order->request_hash) !== 1) {
            return null;
        }
        $snapshot = AcceptedOrderFacts::snapshot($order, $order->line);

        return $snapshot === null ? null : new AcceptedTrainingOrderSnapshot($snapshot, $order->commerceBuyer->user_id, $order->request_id, $order->request_hash, $order->buyer_email_fingerprint);
    }
}
