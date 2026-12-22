<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\PendingApprovals;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** Access' implementation of the core pending-approvals read model. */
final class ApprovalQueue implements PendingApprovals
{
    public function awaiting(int $organizationId, ?int $memberId): Tally
    {
        $open = DB::table('approval_requests')->where('organization_id', $organizationId)->where('status', 'pending')->count();
        $mine = $memberId === null ? 0 : DB::table('approval_steps')
            ->join('approval_requests', 'approval_requests.id', '=', 'approval_steps.request_id')
            ->where('approval_steps.organization_id', $organizationId)
            ->where('approval_steps.approver_id', $memberId)
            ->where('approval_steps.decision', 'pending')
            ->where('approval_requests.status', 'pending')
            ->count();

        return new Tally($mine, $open);
    }

    public function priorities(PriorityContext $context): array
    {
        if ($context->memberId === null || ! $context->can('approvals.decide')) {
            return [];
        }
        $rows = [];
        $steps = DB::table('approval_steps')
            ->join('approval_requests', 'approval_requests.id', '=', 'approval_steps.request_id')
            ->where('approval_steps.organization_id', $context->organizationId)
            ->where('approval_steps.approver_id', $context->memberId)
            ->where('approval_steps.decision', 'pending')
            ->where('approval_requests.status', 'pending')
            // Protected procurement decisions are only actionable from the Operations register.
            ->where(fn ($q) => $q->whereNull('approval_requests.protected_purpose')->orWhere('approval_requests.protected_purpose', '!=', 'procurement_order'))
            ->get(['approval_requests.id', 'approval_requests.subject', 'approval_requests.requested_at']);
        foreach ($steps as $s) {
            $rows[] = new PriorityItem(
                key: 'approval-'.$s->id,
                group: 'Approvals',
                icon: 'ShieldCheck',
                title: (string) $s->subject,
                detail: 'Awaiting your decision · requested '.substr((string) $s->requested_at, 0, 10),
                href: $context->url('access', 'approvals'),
                ownerMemberId: $context->memberId,
                review: true,
            );
        }

        return $rows;
    }
}
