<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;

final class FinanceOrderAccessHolds implements OrderAccessHolds
{
    public function __construct(private readonly AcceptedOrders $orders) {}

    public function active(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }
        $order = $this->orders->find($organizationId, $orderId);
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $order->lineId < 1) {
            return null;
        }
        // No total of active case IDs or private evidence leaves Finance. History is append-only.
        $row = DB::table('order_dispute_cases as c')
            ->leftJoin('order_dispute_holds as h', fn ($join) => $join->on('h.organization_id', '=', 'c.organization_id')->on('h.case_id', '=', 'c.id'))
            ->leftJoin('order_dispute_decisions as d', fn ($join) => $join->on('d.organization_id', '=', 'c.organization_id')->on('d.case_id', '=', 'c.id'))
            ->where('c.organization_id', $organizationId)->where('c.order_id', $orderId)
            ->selectRaw("COUNT(c.id) as cases, COUNT(h.id) as holds, COUNT(d.id) as decisions, COALESCE(SUM(CASE WHEN c.order_line_id <> ? THEN 1 ELSE 0 END),0) as wrong_line, COALESCE(SUM(CASE WHEN h.id IS NOT NULL AND (d.id IS NULL OR d.outcome <> 'dismiss') THEN 1 ELSE 0 END),0) as active_count", [$order->lineId])->first();
        if ($row === null || (int) $row->cases !== (int) $row->holds || (int) $row->wrong_line !== 0) {
            return null;
        }

        return new OrderAccessHoldSnapshot($organizationId, $orderId, $order->lineId, (int) $row->active_count, (int) $row->holds + (int) $row->decisions);
    }

    public function lock(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Order access hold lock requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }

        return $this->active($organizationId, $orderId);
    }
}
