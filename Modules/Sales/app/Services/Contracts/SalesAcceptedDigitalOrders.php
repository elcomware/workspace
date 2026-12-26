<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\AcceptedOrderFacts;
use Modules\Sales\Services\DigitalOrderPin;

final class SalesAcceptedDigitalOrders implements AcceptedDigitalOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedDigitalOrderSnapshot
    {
        return $this->findMany($organizationId, [$orderId])[$orderId] ?? null;
    }

    public function findMany(int $organizationId, array $orderIds): array
    {
        if ($orderIds === [] || count($orderIds) > 25) {
            return [];
        }
        $result = [];
        $orders = SalesOrder::query()->where('organization_id', $organizationId)->where('origin', 'digital')
            ->where('status', 'accepted')->whereIn('id', $orderIds)->with(['line', 'commerceBuyer'])->get();
        foreach ($orders as $order) {
            $snapshot = $this->project($organizationId, $order);
            if ($snapshot !== null) {
                $result[$order->id] = $snapshot;
            }
        }

        return $result;
    }

    private function project(int $organizationId, SalesOrder $order): ?AcceptedDigitalOrderSnapshot
    {
        if (! $order->line instanceof SalesOrderLine || ! $order->commerceBuyer instanceof SalesCommerceBuyer
            || $order->commerceBuyer->organization_id !== $organizationId || $order->commerceBuyer->account_id !== $order->account_id
            || $order->commerceBuyer->user_id === null) {
            return null;
        }
        $pin = DigitalOrderPin::read($order, $order->line);
        $snapshot = AcceptedOrderFacts::snapshot($order, $order->line);
        if ($pin === null || $snapshot === null) {
            return null;
        }

        return new AcceptedDigitalOrderSnapshot($snapshot, $order->commerceBuyer->user_id, $order->request_id, $order->request_hash,
            $pin->release, $pin->capability, $pin->durationDays, $pin->outputFormat, $pin->generationQuota, $pin->accessWindow);
    }
}
