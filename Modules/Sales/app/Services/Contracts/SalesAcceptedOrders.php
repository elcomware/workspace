<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\AcceptedOrderFacts;
use Modules\Sales\Services\DigitalOrderPin;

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

        if ($order->origin === 'digital' && DigitalOrderPin::read($order, $line) === null) {
            return null;
        }

        return AcceptedOrderFacts::snapshot($order, $line);
    }
}
