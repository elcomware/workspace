<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\Access\Approvals;
use App\Contracts\People\PeopleQueueCounts;
use App\Contracts\People\PeopleQueues;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** People's implementation of the core people-desk read model. */
final class PeopleDeskQueues implements PeopleQueues
{
    public function __construct(private readonly Approvals $approvals) {}

    public function queues(int $organizationId): PeopleQueueCounts
    {
        $applications = DB::table('applications')->where('organization_id', $organizationId);
        $plans = DB::table('onboarding_plans')->where('organization_id', $organizationId);
        $active = DB::table('onboarding_tasks')
            ->where('organization_id', $organizationId)
            ->whereNull('completed_at')
            ->distinct()->count('plan_id');

        $leave = DB::table('leave_requests')->where('organization_id', $organizationId)->get(['id', 'approval_id']);
        $ids = $leave->pluck('approval_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $statuses = $ids === [] ? [] : $this->approvals->statuses($organizationId, $ids);
        $pending = $leave->filter(fn (object $r) => $r->approval_id === null || ($statuses[(int) $r->approval_id] ?? 'pending') === 'pending')->count();

        return new PeopleQueueCounts(
            applicationsInReview: new Tally((clone $applications)->whereIn('outcome', ['pending', 'in_review', 'review'])->count(), (clone $applications)->count()),
            activeOnboarding: new Tally($active, (clone $plans)->count()),
            leaveRequests: new Tally($pending, $leave->count()),
        );
    }

    public function priorities(PriorityContext $context): array
    {
        if ($context->memberId === null) {
            return [];
        }
        $rows = [];
        $tasks = DB::table('onboarding_tasks as t')
            ->join('onboarding_plans as p', 'p.id', '=', 't.plan_id')
            ->leftJoin('employees as e', 'e.id', '=', 'p.employee_id')
            ->where('t.organization_id', $context->organizationId)
            ->whereNull('t.completed_at')
            ->where(fn ($q) => $q->where('t.owner_id', $context->memberId)->orWhere('p.owner_id', $context->memberId))
            ->get(['t.id', 't.title', 't.due_on', 't.owner_id', 'p.employee_id', 'e.legal_name']);
        foreach ($tasks as $t) {
            $rows[] = new PriorityItem(
                key: 'onboarding-'.$t->id,
                group: 'Onboarding',
                icon: 'UserRoundCheck',
                title: (string) $t->title,
                detail: implode(' · ', ['Onboarding', (string) ($t->legal_name ?? 'New colleague'), $t->owner_id !== null && (int) $t->owner_id === $context->memberId ? 'You' : 'Coordinator']),
                href: $context->url('people', 'onboarding', ['employee' => $t->employee_id]),
                date: $t->due_on !== null ? substr((string) $t->due_on, 0, 10) : null,
                ownerMemberId: $t->owner_id !== null ? (int) $t->owner_id : null,
            );
        }

        return $rows;
    }
}
