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
        $releases = DB::table('order_dispute_release_requests as r')
            ->join('order_dispute_cases as rc', fn ($join) => $join->on('rc.organization_id', '=', 'r.organization_id')->on('rc.id', '=', 'r.case_id'))
            ->join('order_dispute_decisions as original', fn ($join) => $join->on('original.organization_id', '=', 'r.organization_id')->on('original.case_id', '=', 'r.case_id'))
            ->leftJoin('order_dispute_release_decisions as rd', fn ($join) => $join->on('rd.organization_id', '=', 'r.organization_id')->on('rd.release_request_id', '=', 'r.id')->on('rd.case_id', '=', 'r.case_id'))
            ->where('r.organization_id', $organizationId)->where('rc.order_id', $orderId)
            ->groupBy('r.organization_id', 'r.case_id')
            ->selectRaw("r.organization_id, r.case_id, COUNT(r.id) as requests, COUNT(rd.id) as resolutions, COALESCE(SUM(CASE WHEN rd.outcome = 'approved' THEN 1 ELSE 0 END),0) as approved, COALESCE(SUM(CASE WHEN r.case_binding <> rc.binding OR original.id <> r.continued_decision_id OR original.outcome <> 'continue_hold' OR (rd.id IS NOT NULL AND (rd.reviewer_id <> r.reviewer_id OR rd.reviewer_user_id <> r.reviewer_user_id OR rd.decided_at < r.requested_at OR rd.decided_at >= r.expires_at)) THEN 1 ELSE 0 END),0) as invalid");
        $row = DB::table('order_dispute_cases as c')
            ->leftJoin('order_dispute_holds as h', fn ($join) => $join->on('h.organization_id', '=', 'c.organization_id')->on('h.case_id', '=', 'c.id'))
            ->leftJoin('order_dispute_decisions as d', fn ($join) => $join->on('d.organization_id', '=', 'c.organization_id')->on('d.case_id', '=', 'c.id'))
            ->leftJoinSub($releases, 'r', fn ($join) => $join->on('r.organization_id', '=', 'c.organization_id')->on('r.case_id', '=', 'c.id'))
            ->where('c.organization_id', $organizationId)->where('c.order_id', $orderId)
            ->selectRaw("COUNT(c.id) as cases, COUNT(h.id) as holds, COUNT(d.id) as decisions, COALESCE(SUM(r.requests),0) as release_requests, COALESCE(SUM(r.resolutions),0) as release_decisions, COALESCE(SUM(r.invalid),0) as invalid_releases, COALESCE(SUM(CASE WHEN c.order_line_id <> ? THEN 1 ELSE 0 END),0) as wrong_line, COALESCE(SUM(CASE WHEN h.id IS NOT NULL AND (d.id IS NULL OR d.outcome <> 'dismiss') AND COALESCE(r.approved,0) = 0 THEN 1 ELSE 0 END),0) as active_count", [$order->lineId])->first();
        if ($row === null || (int) $row->cases !== (int) $row->holds || (int) $row->wrong_line !== 0 || (int) $row->invalid_releases !== 0) {
            return null;
        }

        return new OrderAccessHoldSnapshot($organizationId, $orderId, $order->lineId, (int) $row->active_count, (int) $row->holds + (int) $row->decisions + (int) $row->release_requests + (int) $row->release_decisions);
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
