<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Finance\OrderBilling;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrderDisputeReleaseRegister
{
    public function __construct(private readonly OrderDisputeCases $cases, private readonly OrderRefundHoldRestrictions $refunds, private readonly Approvals $approvals, private readonly OrderBilling $billing) {}

    /**
     * Redacted latest release review metadata, bounded to the selected case.
     *
     * @return array<string,mixed>
     */
    public function selected(Organization $org, Membership $actor, int $caseId, string $status, bool $canReview): array
    {
        $rows = DB::table('order_dispute_release_requests as r')
            ->join('memberships as rq', fn ($j) => $j->on('rq.organization_id', 'r.organization_id')->on('rq.id', 'r.requester_id'))
            ->join('memberships as rv', fn ($j) => $j->on('rv.organization_id', 'r.organization_id')->on('rv.id', 'r.reviewer_id'))
            ->join('users as qu', 'qu.id', 'rq.user_id')->join('users as vu', 'vu.id', 'rv.user_id')
            ->leftJoin('order_dispute_release_decisions as d', fn ($j) => $j->on('d.organization_id', 'r.organization_id')->on('d.release_request_id', 'r.id')->on('d.case_id', 'r.case_id'))
            ->where('r.organization_id', $org->id)->where('r.case_id', $caseId)->orderByDesc('r.id')
            ->limit(11)->get(['r.id', 'r.requested_at', 'r.expires_at', 'd.decided_at', 'd.outcome', 'qu.name as requester', 'vu.name as reviewer', 'r.reviewer_id', 'r.reviewer_user_id', 'r.requester_user_id']);
        $history = [];
        foreach ($rows->take(10) as $row) {
            $state = $row->outcome ?? (now()->gte($row->expires_at) ? 'expired' : 'pending');
            $history[] = ['id' => (int) $row->id, 'status' => $state, 'requested' => $row->requested_at, 'expires' => $row->expires_at,
                'decided' => $row->decided_at, 'requester' => $row->requester, 'reviewer' => $row->reviewer,
                'canReview' => $canReview && $status === 'continued' && $state === 'pending' && (int) $row->reviewer_id === $actor->id && (int) $row->reviewer_user_id === $actor->user_id && (int) $row->requester_user_id !== $actor->user_id];
        }
        $latest = $history[0] ?? null;
        $available = $status === 'continued' && $this->available($org, $caseId);

        return ['canRequest' => $available && ($latest['status'] ?? null) !== 'pending', 'available' => $available,
            'latest' => $latest, 'history' => $history, 'hasMore' => $rows->count() > 10];
    }

    public function available(Organization $org, int $caseId): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        try {
            return DB::transaction(function () use ($org, $caseId): bool {
                $case = $this->cases->lockContinuedHold($org, $caseId);

                return $this->refunds->canRelease($org->id, $caseId) && $this->billing->lock($org->id, $case->order_id) !== null;
            });
        } catch (ValidationException|ModelNotFoundException) {
            return false;
        }
    }

    /** @return list<array{id:int,name:string}> */
    public function reviewers(Organization $org, Membership $actor, int $caseId): array
    {
        return DB::transaction(function () use ($org, $actor, $caseId): array {
            $case = $this->cases->lockContinuedHold($org, $caseId);
            if (! $this->refunds->canRelease($org->id, $caseId) || $this->billing->lock($org->id, $case->order_id) === null) {
                throw ValidationException::withMessages(['release' => __('commerce-dispute.unavailable')]);
            }

            return $this->approvals->configurationReviewers($org->id, $actor->user_id, $case->requester_user_id);
        });
    }
}
