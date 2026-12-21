<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Employee;
use Modules\People\Models\OnboardingPlan;
use Modules\People\Models\OnboardingTask;

/**
 * Onboarding plans: six default milestones from preparation to the
 * first-month check-in, an owner who coordinates and assignees who report.
 */
final class OnboardingDesk
{
    public const array STATUSES = ['To do', 'In progress', 'Blocked', 'Done'];

    public function __construct(private readonly AuditTrail $audit) {}

    public function start(Organization $organization, Membership $actor, Employee $employee, int $ownerId, string $starts): OnboardingPlan
    {
        if ($employee->organization_id !== $organization->id) {
            abort(404);
        }
        $this->assertMember($organization, $ownerId, 'owner_id');
        if ($ownerId === $employee->member_id) {
            throw ValidationException::withMessages(['owner_id' => 'Choose a different member to oversee onboarding.']);
        }
        if (OnboardingPlan::query()->where('organization_id', $organization->id)->where('employee_id', $employee->id)->exists()) {
            throw ValidationException::withMessages(['employee_id' => 'This colleague already has an onboarding plan.']);
        }

        return DB::transaction(function () use ($organization, $actor, $employee, $ownerId, $starts): OnboardingPlan {
            $plan = OnboardingPlan::create([
                'organization_id' => $organization->id,
                'employee_id' => $employee->id,
                'owner_id' => $ownerId,
                'starts' => Carbon::parse($starts)->toDateString(),
                'ends' => null,
                'status' => 'active',
            ]);
            $this->addMilestones($organization, $employee);
            $this->audit->record($organization, $actor, 'people.onboarding.started', 'onboarding_plan', $plan->id, ['employee_id' => $employee->id]);

            return $plan;
        });
    }

    /** Adds the default milestones to the employee's plan when it has none yet. */
    public function addMilestones(Organization $organization, Employee $employee): void
    {
        $plan = OnboardingPlan::query()->where('organization_id', $organization->id)->where('employee_id', $employee->id)->first();
        if (! $plan instanceof OnboardingPlan || $plan->tasks()->exists()) {
            return;
        }
        $owner = $plan->owner_id;
        $lead = $employee->manager_id !== null
            ? (Employee::query()->whereKey($employee->manager_id)->value('member_id') ?? $owner)
            : $owner;
        $starter = $employee->member_id ?? $owner;
        $milestones = [
            ['Confirm the start date and send the welcome pack', $owner, -3],
            ['Prepare equipment and arrange account access', $owner, -1],
            ['Review team contacts and working agreements', $starter, 0],
            ['Agree the first week’s priorities together', $lead, 2],
            ['Review the first week and identify support needs', $owner, 7],
            ['Hold the first-month check-in', $lead, 30],
        ];
        foreach ($milestones as [$title, $assignee, $offset]) {
            OnboardingTask::create([
                'organization_id' => $organization->id,
                'plan_id' => $plan->id,
                'owner_id' => (int) $assignee,
                'title' => $title,
                'due_on' => $plan->starts->copy()->addDays($offset)->toDateString(),
                'status' => 'To do',
            ]);
        }
    }

    /** Changes owner and start date; unfinished milestones move by the same number of days. */
    public function updatePlan(Organization $organization, Membership $actor, OnboardingPlan $plan, int $ownerId, string $starts, bool $transfer): void
    {
        if ($plan->organization_id !== $organization->id) {
            abort(404);
        }
        $this->assertMember($organization, $ownerId, 'owner_id');
        $employee = Employee::query()->findOrFail($plan->employee_id);
        if ($ownerId === $employee->member_id) {
            throw ValidationException::withMessages(['owner_id' => 'Choose a different member to oversee onboarding.']);
        }

        DB::transaction(function () use ($organization, $actor, $plan, $ownerId, $starts, $transfer): void {
            $delta = (int) $plan->starts->diffInDays(Carbon::parse($starts), false);
            foreach ($plan->tasks()->where('status', '!=', 'Done')->get() as $task) {
                $task->update([
                    'due_on' => $task->due_on->copy()->addDays($delta)->toDateString(),
                    'owner_id' => $transfer && $task->owner_id === $plan->owner_id ? $ownerId : $task->owner_id,
                ]);
            }
            $plan->update(['owner_id' => $ownerId, 'starts' => Carbon::parse($starts)->toDateString()]);
            $this->audit->record($organization, $actor, 'people.onboarding.updated', 'onboarding_plan', $plan->id, []);
        });
    }

    /**
     * Adds or updates a milestone. Only managers of the plan may change the
     * title, assignee and due date; assignees may report status and notes.
     *
     * @param  array{title: string|null, assignee: int|null, due: string|null, status: string, note: string}  $data
     */
    public function saveTask(Organization $organization, Membership $actor, OnboardingPlan $plan, ?OnboardingTask $task, bool $manage, array $data): OnboardingTask
    {
        if ($plan->organization_id !== $organization->id || ($task !== null && $task->plan_id !== $plan->id)) {
            abort(404);
        }
        if (! $manage && ($task === null || $task->owner_id !== $actor->id)) {
            abort(403);
        }
        if ($data['status'] === 'Blocked' && trim($data['note']) === '') {
            throw ValidationException::withMessages(['note' => 'Tell the owner what is blocking this task.']);
        }
        if ($manage && $data['assignee'] !== null) {
            $this->assertMember($organization, $data['assignee'], 'assignee');
        }

        $values = [
            'status' => $data['status'],
            'note' => trim($data['note']) !== '' ? trim($data['note']) : null,
            'completed_at' => $data['status'] === 'Done' ? ($task->completed_at ?? now()) : null,
            'completed_by_id' => $data['status'] === 'Done' ? ($task->completed_by_id ?? $actor->id) : null,
        ];
        if ($manage) {
            $values += array_filter([
                'title' => $data['title'] !== null ? trim($data['title']) : null,
                'owner_id' => $data['assignee'],
                'due_on' => $data['due'],
            ], fn ($v) => $v !== null && $v !== '');
        }

        if ($task === null) {
            if (($values['title'] ?? '') === '' || ! isset($values['owner_id'], $values['due_on'])) {
                throw ValidationException::withMessages(['title' => 'Enter a milestone title, assignee and due date.']);
            }
            $task = OnboardingTask::create(['organization_id' => $organization->id, 'plan_id' => $plan->id] + $values);
        } else {
            $task->update($values);
        }

        $open = $plan->tasks()->where('status', '!=', 'Done')->exists();
        $plan->update(['status' => $open ? 'active' : 'completed']);
        $this->audit->record($organization, $actor, 'people.onboarding.task_saved', 'onboarding_task', $task->id, ['status' => $task->status]);

        return $task;
    }

    private function assertMember(Organization $organization, int $memberId, string $field): void
    {
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($memberId)->exists()) {
            throw ValidationException::withMessages([$field => 'Choose a member of this organisation.']);
        }
    }
}
