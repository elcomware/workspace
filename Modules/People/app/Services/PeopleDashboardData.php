<?php

namespace Modules\People\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\OrganizationLocations;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Modules\People\Models\Application;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\HiringStage;
use Modules\People\Models\Interview;
use Modules\People\Models\JobOffer;
use Modules\People\Models\LeaveBalance;
use Modules\People\Models\LeaveRequest;
use Modules\People\Models\LeaveType;
use Modules\People\Models\OnboardingPlan;
use Modules\People\Models\OnboardingTask;
use Modules\People\Models\Position;
use Modules\People\Models\Vacancy;

/**
 * Builds the People desk props (directory, organisation, hiring, onboarding,
 * leave and the team desk) in the shapes the v11 prototype screens use.
 */
final class PeopleDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly MemberDirectory $members,
        private readonly OrganizationUnits $units,
        private readonly OrganizationLocations $locations,
        private readonly PortfolioSnapshot $portfolio,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $orgId = $organization->id;
        $unitNames = [];
        foreach ($this->units->forOrganization($orgId) as $unit) {
            $unitNames[$unit->id] = $unit->name;
        }
        $locationNames = [];
        foreach ($this->locations->forOrganization($orgId) as $location) {
            $locationNames[$location->id] = $location->name;
        }
        $memberNames = $this->members->displayNames($orgId);

        $positions = Position::query()->where('organization_id', $orgId)->orderBy('title')->get();
        $employees = Employee::query()->where('organization_id', $orgId)->whereNull('left_on')
            ->with(['contracts' => fn ($q) => $q->orderByDesc('starts')->orderByDesc('id')])
            ->orderBy('id')->get();

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('people.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $canAssignTasks = $canManage || in_array('delivery.manage', $permissions, true);
        $me = $employees->firstWhere('member_id', $membership->id);

        $fullPlanEmployees = $me === null ? [] : array_values($employees
            ->filter(fn (Employee $employee): bool => $employee->id === $me->id || $employee->manager_id === $me->id)
            ->map(fn (Employee $employee): int => $employee->id)->all());

        $staff = $employees->map(function (Employee $e) use ($positions, $unitNames, $locationNames, $organization): array {
            /** @var EmploymentContract|null $contract */
            $contract = $e->contracts->first();
            $position = $contract ? $positions->firstWhere('id', $contract->position_id) : null;
            $unit = $position ? ($unitNames[$position->unit_id] ?? 'Unassigned') : 'Unassigned';

            return [
                'id' => $e->id,
                'member_id' => $e->member_id,
                'staff_no' => $e->staff_no,
                'name' => $e->legal_name,
                'role' => $position->title ?? 'Unassigned',
                'position_id' => $position?->id,
                'unit_id' => $position?->unit_id,
                'unit' => $unit,
                'team' => $unit,
                'branch' => $organization->name,
                'location' => $locationNames[$e->location_id] ?? '—',
                'location_id' => $e->location_id,
                'manager' => $e->manager_id,
                'hired_on' => $e->hired_on->toDateString(),
            ];
        })->values()->all();

        // The directory is shared, but employment terms are private to HR and the employee.
        $contracts = $employees->filter(fn (Employee $e): bool => $canManage || $e->id === $me?->id)->map(function (Employee $e): ?array {
            /** @var EmploymentContract|null $c */
            $c = $e->contracts->first();

            return $c ? [
                'id' => $c->id,
                'employee' => $e->id,
                'category' => $c->category,
                'starts' => $c->starts->toDateString(),
                'expires' => $c->ends?->toDateString() ?? '',
                'base' => (float) $c->base_pay,
                'currency' => $c->currency,
                'frequency' => $c->frequency,
                'status' => $c->ends !== null && $c->ends->isPast() ? 'Ended' : 'Signed',
            ] : null;
        })->filter()->values()->all();

        $leaveRequests = LeaveRequest::query()->where('organization_id', $orgId)
            ->when(! $canManage, fn ($query) => $query->where('employee_id', $me?->id))
            ->with('leaveType')->orderByDesc('starts')->get();
        $statuses = $this->approvals->statuses($orgId, $leaveRequests->pluck('approval_id')->all());

        return [
            'organization' => ['id' => $orgId, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'canManage' => $canManage,
            'canAssignTasks' => $canAssignTasks,
            'currentMemberId' => $membership->id,
            'currentEmployeeId' => $me?->id,
            'members' => collect($memberNames)->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'staff' => $staff,
            'contracts' => $contracts,
            'positions' => $positions->map(fn (Position $p): array => [
                'id' => $p->id, 'title' => $p->title, 'grade' => $p->grade, 'unit_id' => $p->unit_id, 'unit' => $unitNames[$p->unit_id] ?? '—',
            ])->values()->all(),
            'units' => collect($unitNames)->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'locations' => collect($locationNames)->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'leaveTypes' => LeaveType::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name'])
                ->map(fn (LeaveType $t): array => ['id' => $t->id, 'name' => $t->name])->values()->all(),
            ...$this->hiring($orgId, $positions, $unitNames, $locationNames, $memberNames, $canManage),
            'onboarding' => $this->onboarding($orgId, $membership->id, $canManage, $fullPlanEmployees),
            'leave' => $leaveRequests->map(fn (LeaveRequest $l): array => [
                'id' => $l->id,
                'employee' => $l->employee_id,
                'type' => $l->leaveType->name,
                'from' => $l->starts->toDateString(),
                'to' => $l->ends->toDateString(),
                'days' => (float) $l->days,
                'reason' => (string) $l->reason,
                'status' => match ($statuses[$l->approval_id] ?? 'pending') {
                    'approved' => 'Approved',
                    'rejected', 'declined', 'cancelled' => 'Declined',
                    default => 'Requested',
                },
            ])->values()->all(),
            'balances' => LeaveBalance::query()->where('organization_id', $orgId)
                ->when(! $canManage, fn ($query) => $query->where('employee_id', $me?->id))->get()
                ->groupBy(fn (LeaveBalance $b): string => $b->employee_id.'-'.$b->year)
                ->map(fn ($group): array => [
                    'employee' => (int) $group->first()->employee_id,
                    'year' => (int) $group->first()->year,
                    'days' => (float) $group->sum(fn (LeaveBalance $b): float => (float) $b->granted + (float) $b->carried),
                ])->values()->all(),
            'tasks' => $canAssignTasks ? $this->tasks($orgId) : [],
        ];
    }

    /**
     * @param  Collection<int, Position>  $positions
     * @param  array<int, string>  $unitNames
     * @param  array<int, string>  $locationNames
     * @param  array<int, string>  $memberNames
     * @return array{jobs: list<array<string, mixed>>, candidates: list<array<string, mixed>>}
     */
    private function hiring(int $orgId, Collection $positions, array $unitNames, array $locationNames, array $memberNames, bool $canManage): array
    {
        $vacancies = Vacancy::query()->where('organization_id', $orgId)
            ->with(['stages' => fn ($q) => $q->orderBy('position'), 'stages.criteria'])
            ->orderByDesc('id')->get();

        $jobs = [];
        foreach ($vacancies as $v) {
            $position = $positions->firstWhere('id', $v->position_id);
            $criteria = [];
            foreach ($v->stages as $stage) {
                foreach ($stage->criteria as $criterion) {
                    $criteria[$criterion->name] = true;
                }
            }
            $closing = $v->closes_at?->toDateString() ?? '';
            $jobs[] = [
                'id' => $v->id,
                'position_id' => $v->position_id,
                'title' => $position->title ?? '—',
                'unit' => $position ? ($unitNames[$position->unit_id] ?? '—') : '—',
                'unit_id' => $position?->unit_id,
                'location' => $v->location_id !== null ? ($locationNames[$v->location_id] ?? '—') : (array_values($locationNames)[0] ?? '—'),
                'location_id' => $v->location_id,
                'description' => $position->description ?? '',
                'closing' => $closing,
                'stages' => $v->stages->map(fn (HiringStage $s): array => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'criteria' => $s->criteria->map(fn ($c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
                ])->values()->all(),
                'criteria' => array_keys($criteria),
                'status' => match ($v->status) {
                    'open', 'published' => 'Published',
                    'closed', 'filled' => 'Closed',
                    default => 'Draft',
                },
            ];
        }

        if (! $canManage) {
            return ['jobs' => $jobs, 'candidates' => []];
        }

        $applications = Application::query()->where('organization_id', $orgId)
            ->with(['candidate', 'interviews.scores.criterion', 'interviews.stage', 'offers' => fn ($q) => $q->orderByDesc('id'), 'offers.employee'])
            ->orderByDesc('applied_at')->get();

        $candidates = [];
        foreach ($applications as $a) {
            $vacancy = $vacancies->firstWhere('id', $a->vacancy_id);
            $stageIds = $vacancy ? $vacancy->stages->pluck('id')->all() : [];
            $done = $a->interviews->where('status', 'completed');
            $scores = $done->flatMap(fn (Interview $i) => $i->scores->pluck('score'))->map(fn ($s): float => (float) $s);
            /** @var JobOffer|null $offer */
            $offer = $a->offers->first();
            $status = match ($a->outcome) {
                'offer' => 'Offer',
                'declined' => 'Declined',
                'withdrawn' => 'Withdrawn',
                'hired' => 'Hired',
                default => 'In review',
            };
            $candidates[] = [
                'id' => $a->id,
                'job' => $a->vacancy_id,
                'name' => $a->candidate->full_name,
                'email' => $a->candidate->email,
                'source' => $a->source ?? 'Careers page',
                'experience' => (string) $a->experience,
                'portfolio' => (string) $a->portfolio,
                'applied' => $a->applied_at->toDateString(),
                'stage' => min(count($stageIds), $done->pluck('stage_id')->unique()->count()),
                'status' => $status,
                'score' => $scores->isEmpty() ? 0 : round($scores->avg(), 2),
                'decision' => (string) $a->decision_note,
                'message' => (string) $a->message,
                'salary' => $offer?->base_pay !== null ? (float) $offer->base_pay : 0,
                'start' => $offer?->starts_on?->toDateString() ?? '',
                'terms' => (string) $offer?->terms,
                'employee' => $offer?->employee?->id,
                'assessments' => $done->sortBy('scheduled_at')->map(fn (Interview $i): array => [
                    'id' => $i->id,
                    'stage' => $i->stage->name,
                    'at' => $i->scheduled_at->toDateString(),
                    'reviewer' => $memberNames[(int) ($i->scores->first()->reviewer_id ?? 0)] ?? 'Panel',
                    'notes' => (string) $i->notes,
                    'ratings' => $i->scores->map(fn ($s): array => ['criterion' => $s->criterion->name, 'score' => (float) $s->score])->values()->all(),
                ])->values()->all(),
            ];
        }

        return ['jobs' => $jobs, 'candidates' => $candidates];
    }

    /**
     * @param  list<int>  $fullPlanEmployees
     * @return list<array<string, mixed>>
     */
    private function onboarding(int $orgId, int $memberId, bool $canManage, array $fullPlanEmployees): array
    {
        return array_values(OnboardingPlan::query()->where('organization_id', $orgId)
            ->when(! $canManage, fn ($query) => $query->where(fn ($scope) => $scope
                ->whereIn('employee_id', $fullPlanEmployees)
                ->orWhere('owner_id', $memberId)
                ->orWhereHas('tasks', fn ($tasks) => $tasks->where('owner_id', $memberId))))
            ->with(['tasks' => fn ($q) => $q->orderBy('due_on')->orderBy('id')])
            ->orderByDesc('starts')->get()
            ->map(fn (OnboardingPlan $plan): array => [
                'id' => $plan->id,
                'employee' => $plan->employee_id,
                'owner' => $plan->owner_id,
                'starts' => $plan->starts->toDateString(),
                'tasks' => $plan->tasks
                    ->filter(fn (OnboardingTask $t): bool => $canManage || $plan->owner_id === $memberId
                        || in_array($plan->employee_id, $fullPlanEmployees, true) || $t->owner_id === $memberId)
                    ->map(fn (OnboardingTask $t): array => [
                        'id' => $t->id,
                        'title' => $t->title,
                        'assignee' => $t->owner_id,
                        'due' => $t->due_on->toDateString(),
                        'status' => $t->status,
                        'note' => (string) $t->note,
                        'completedBy' => $t->completed_by_id,
                        'completedOn' => $t->completed_at?->toDateString() ?? '',
                    ])->values()->all(),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function tasks(int $orgId): array
    {
        $portfolio = $this->portfolio->portfolio($orgId);
        $projects = [];
        foreach ($portfolio->projects as $project) {
            $projects[$project->id] = $project->name;
        }

        $tasks = [];
        foreach ($portfolio->tasks as $t) {
            $tasks[] = [
                'id' => $t->id,
                'title' => $t->title,
                'projectId' => $t->projectId,
                'project' => $projects[$t->projectId] ?? 'Unassigned',
                'points' => $t->points,
                'status' => $t->status,
                'due' => $t->due ?? '',
                'assignee' => $t->assigneeMemberId,
            ];
        }

        return $tasks;
    }
}
