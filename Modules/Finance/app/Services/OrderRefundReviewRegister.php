<?php

namespace Modules\Finance\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class OrderRefundReviewRegister
{
    public function __construct(private readonly OrderRefundReservations $refunds, private readonly OrderRefundReturnRegister $returns) {}

    /** @return array<string,mixed> */
    public function selected(Organization $org, Membership $actor, int $caseId, int $orderId, string $caseStatus, bool $canReview): array
    {
        $rows = DB::table('order_refund_reservations as r')
            ->join('memberships as rq', fn ($j) => $j->on('rq.organization_id', 'r.organization_id')->on('rq.id', 'r.requester_id'))
            ->join('memberships as rv', fn ($j) => $j->on('rv.organization_id', 'r.organization_id')->on('rv.id', 'r.reviewer_id'))
            ->join('users as qu', 'qu.id', 'rq.user_id')
            ->join('users as vu', 'vu.id', 'rv.user_id')
            ->leftJoin('order_refund_reservation_decisions as d', fn ($j) => $j->on('d.organization_id', 'r.organization_id')->on('d.reservation_id', 'r.id'))
            ->where('r.organization_id', $org->id)->where('r.case_id', $caseId)->orderByDesc('r.id')
            ->limit(11)->get(['r.id', 'r.amount', 'r.currency', 'r.minor_units', 'r.requested_at', 'd.decided_at', 'd.outcome', 'qu.name as requester', 'vu.name as reviewer', 'r.reviewer_id', 'r.reviewer_user_id', 'r.requester_user_id']);
        $history = [];
        foreach ($rows->take(10) as $row) {
            $status = $row->outcome ?? 'pending';
            $history[] = ['id' => (int) $row->id, 'status' => $status, 'amount' => (string) $row->amount, 'currency' => $row->currency, 'minorUnits' => (int) $row->minor_units,
                'requested' => $row->requested_at, 'decided' => $row->decided_at, 'requester' => $row->requester, 'reviewer' => $row->reviewer,
                'canReview' => $canReview && $caseStatus === 'continued' && $status === 'pending' && (int) $row->reviewer_id === $actor->id && (int) $row->reviewer_user_id === $actor->user_id && (int) $row->requester_user_id !== $actor->user_id];
        }
        $enabled = config('finance-refund-review.enabled') === true;
        $canRequest = false;
        if ($enabled && $caseStatus === 'continued' && DB::getDriverName() === 'pgsql') {
            try {
                $canRequest = $this->refunds->sourceOptions($org, $actor, $caseId) !== [];
            } catch (ValidationException|ModelNotFoundException|HttpExceptionInterface) {
                // Unavailable source is not merely a zero balance.
            }
        }

        $returns = $this->returns->selected($org, $actor, $orderId, array_column($history, 'id'), $canReview);
        foreach ($history as &$record) {
            $returnRecords = $returns['records'][$record['id']] ?? [];
            $record['returnReviews'] = $returnRecords['history'] ?? [];
            $record['returnHasMore'] = $returnRecords['hasMore'] ?? false;
            $record['canRequestReturn'] = $returns['enabled'] && $caseStatus === 'continued' && $record['status'] === 'approved' && ! in_array($record['id'], $returns['blocked'], true);
        }
        unset($record);

        return ['returnEnabled' => $returns['enabled'], 'net' => $returns['net'], 'enabled' => $enabled, 'canRequest' => $canRequest, 'history' => $history, 'hasMore' => $rows->count() > 10];
    }
}
