<?php

namespace Modules\People\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ApprovalDecisions;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\TaskAssignments;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\People\Actions\CreatePosition;
use Modules\People\Actions\HiringDesk;
use Modules\People\Actions\OnboardingDesk;
use Modules\People\Actions\OpenVacancy;
use Modules\People\Actions\RequestLeave;
use Modules\People\Actions\SubmitApplication;
use Modules\People\Actions\UpdateEmployeeAssignment;
use Modules\People\Actions\UpdateEmployeeManager;
use Modules\People\Models\Application;
use Modules\People\Models\Employee;
use Modules\People\Models\LeaveRequest;
use Modules\People\Models\OnboardingPlan;
use Modules\People\Models\OnboardingTask;
use Modules\People\Models\Vacancy;
use Modules\People\Services\PeopleDashboardData;

final class PeopleController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, PeopleDashboardData $data): Response|RedirectResponse
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        $props = $data->forOrganization($organization, $membership);
        if ($request->query('view') === 'team' && ! $props['canAssignTasks']) {
            // The former read-only Team view was the same organisation chart.
            return redirect()->route('people.index', ['organization' => $organization->slug, 'view' => 'organisation']);
        }

        return Inertia::render('people/index', $props);
    }

    public function storePosition(Request $request, Organization $organization, CreatePosition $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'people.manage'), 403);
        $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:120'],
            'grade' => ['required', 'string', 'max:40'],
            'reports_to_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'unit_id' => $request->integer('unit_id'),
            'title' => $request->string('title')->toString(),
            'grade' => $request->string('grade')->toString(),
            'reports_to_id' => $request->filled('reports_to_id') ? $request->integer('reports_to_id') : null,
            'description' => $request->string('description')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Position created.']);

        return back();
    }

    public function storeVacancy(Request $request, Organization $organization, OpenVacancy $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'people.manage'), 403);
        $request->validate([
            'position_id' => ['required', 'integer', 'min:1'],
            'closes_at' => ['nullable', 'date'],
            'status' => ['required', 'string', 'max:24'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'position_id' => $request->integer('position_id'),
            'closes_at' => $request->filled('closes_at') ? $request->string('closes_at')->toString() : null,
            'status' => $request->string('status')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vacancy opened.']);

        return back();
    }

    public function storeApplication(Request $request, Organization $organization, Vacancy $vacancy, SubmitApplication $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'people.manage'), 403);
        $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:32'],
            'source' => ['nullable', 'string', 'max:120'],
            'portfolio' => ['nullable', 'string', 'max:500'],
        ]);

        $application = $action->handle($organization, $vacancy, [
            'full_name' => $request->string('full_name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->filled('phone') ? $request->string('phone')->toString() : null,
        ]);

        $application->update([
            'source' => $request->filled('source') ? $request->string('source')->trim()->toString() : 'Direct application',
            'portfolio' => $request->filled('portfolio') ? $request->string('portfolio')->trim()->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Application recorded.']);

        return back();
    }

    public function updateManager(Request $request, Organization $organization, Employee $employee, UpdateEmployeeManager $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'people.manage'), 403);
        $request->validate(['manager_id' => ['nullable', 'integer', 'min:1']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $employee, $request->filled('manager_id') ? $request->integer('manager_id') : null);

        return back();
    }

    public function storeLeave(Request $request, Organization $organization, RequestLeave $action): RedirectResponse
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'leave_type_id' => ['required', 'integer', 'min:1'],
            'starts' => ['required', 'date'],
            'ends' => ['required', 'date', 'after_or_equal:starts'],
            'days' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $manage = $this->access->hasPermission($request->user(), $organization, 'people.manage');
        $own = ! $manage && $this->access->hasPermission($request->user(), $organization, 'approvals.request')
            && Employee::query()->where('organization_id', $organization->id)->whereKey($request->integer('employee_id'))
                ->where('member_id', $actor->id)->whereNull('left_on')->exists();
        abort_unless($manage || $own, 403);

        $leave = $action->handle($organization, $actor, [
            'employee_id' => $request->integer('employee_id'),
            'leave_type_id' => $request->integer('leave_type_id'),
            'starts' => $request->string('starts')->toString(),
            'ends' => $request->string('ends')->toString(),
            'days' => $request->string('days')->toString(),
        ]);

        if ($request->filled('reason')) {
            $leave->update(['reason' => $request->string('reason')->trim()->toString()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Leave request submitted.']);

        return back();
    }

    public function updateAssignment(Request $request, Organization $organization, Employee $employee, UpdateEmployeeAssignment $action): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'position_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'manager_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $action->handle($organization, $this->actor($request), $employee, $request->integer('position_id'), $request->integer('location_id'), $request->filled('manager_id') ? $request->integer('manager_id') : null);

        return $this->done('Reporting line updated.');
    }

    public function storeRole(Request $request, Organization $organization, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $desk->saveRole($organization, $this->actor($request), null, $this->roleData($request));

        return $this->done('Position saved.');
    }

    public function updateRole(Request $request, Organization $organization, int $vacancy, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $record = Vacancy::query()->where('organization_id', $organization->id)->findOrFail($vacancy);
        $desk->saveRole($organization, $this->actor($request), $record, $this->roleData($request));

        return $this->done('Position saved.');
    }

    public function roleStatus(Request $request, Organization $organization, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
            'status' => ['required', 'in:open,closed'],
        ]);
        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', (array) $request->input('ids')));
        $desk->setStatus($organization, $this->actor($request), $ids, $request->string('status')->toString());

        return $this->done($request->string('status')->toString() === 'open' ? 'Position published to the careers page.' : 'Position closed to new applications.');
    }

    public function storeInterview(Request $request, Organization $organization, int $application, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'scores' => ['required', 'array', 'min:1'],
            'scores.*' => ['required', 'integer', 'between:1,5'],
            'evidence' => ['required', 'string', 'max:500'],
            'notes' => ['required', 'string', 'max:5000'],
        ]);
        $scores = [];
        foreach ((array) $request->input('scores') as $criterion => $score) {
            $scores[(int) $criterion] = (int) $score;
        }
        $desk->recordInterview($organization, $this->actor($request), $this->application($organization, $application), $scores, $request->string('evidence')->toString(), $request->string('notes')->toString());

        return $this->done('Interview recorded.');
    }

    public function decide(Request $request, Organization $organization, int $application, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'outcome' => ['required', 'in:offer,declined,withdrawn'],
            'reason' => ['required', 'string', 'max:2000'],
            'message' => ['required', 'string', 'max:10000'],
            'salary' => ['required_if:outcome,offer', 'nullable', 'numeric', 'min:0', 'max:10000000000'],
            'start' => ['required_if:outcome,offer', 'nullable', 'date'],
            'terms' => ['required_if:outcome,offer', 'nullable', 'string', 'max:10000'],
        ]);
        $offer = $request->string('outcome')->toString() === 'offer';
        $desk->decide($organization, $this->actor($request), $this->application($organization, $application), [
            'outcome' => $request->string('outcome')->toString(),
            'reason' => $request->string('reason')->trim()->toString(),
            'message' => $request->string('message')->trim()->toString(),
            'salary' => $offer ? (float) $request->input('salary') : null,
            'start' => $offer ? $request->string('start')->toString() : null,
            'terms' => $offer ? $request->string('terms')->trim()->toString() : null,
        ]);

        return $this->done('Decision and correspondence saved.');
    }

    public function hire(Request $request, Organization $organization, int $application, HiringDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'manager_id' => ['nullable', 'integer', 'min:1'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'accepted' => ['accepted'],
        ]);
        $employee = $desk->convert($organization, $this->actor($request), $this->application($organization, $application), $request->filled('manager_id') ? $request->integer('manager_id') : null, $request->integer('owner_id'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Employee, contract and onboarding plan created.']);

        return redirect()->route('people.index', ['organization' => $organization->slug, 'open' => $employee->id]);
    }

    public function startOnboarding(Request $request, Organization $organization, OnboardingDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'starts' => ['required', 'date'],
        ]);
        $employee = Employee::query()->where('organization_id', $organization->id)->findOrFail($request->integer('employee_id'));
        $desk->start($organization, $this->actor($request), $employee, $request->integer('owner_id'), $request->string('starts')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Onboarding plan created.']);

        return redirect()->route('people.index', ['organization' => $organization->slug, 'view' => 'onboarding', 'open' => $employee->id]);
    }

    public function updateOnboarding(Request $request, Organization $organization, int $plan, OnboardingDesk $desk): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'owner_id' => ['required', 'integer', 'min:1'],
            'starts' => ['required', 'date'],
            'transfer' => ['boolean'],
        ]);
        $record = OnboardingPlan::query()->where('organization_id', $organization->id)->findOrFail($plan);
        $desk->updatePlan($organization, $this->actor($request), $record, $request->integer('owner_id'), $request->string('starts')->toString(), $request->boolean('transfer'));

        return $this->done('Onboarding plan updated.');
    }

    public function storeMilestone(Request $request, Organization $organization, int $plan, OnboardingDesk $desk): RedirectResponse
    {
        return $this->saveMilestone($request, $organization, $plan, null, $desk);
    }

    public function updateMilestone(Request $request, Organization $organization, int $plan, int $task, OnboardingDesk $desk): RedirectResponse
    {
        return $this->saveMilestone($request, $organization, $plan, $task, $desk);
    }

    public function decideLeave(Request $request, Organization $organization, int $leave, ApprovalDecisions $decisions, AuditTrail $audit): RedirectResponse
    {
        $this->authorizeManage($request, $organization);
        $request->validate([
            'status' => ['required', 'in:Approved,Declined'],
            'note' => ['required', 'string', 'max:2000'],
        ]);
        $record = LeaveRequest::query()->where('organization_id', $organization->id)->findOrFail($leave);
        $actor = $this->actor($request);
        $decisions->decide($organization, $actor, $record->approval_id, $request->string('status')->toString() === 'Approved', $request->string('note')->trim()->toString());
        $audit->record($organization, $actor, 'people.leave.decided', 'leave_request', $record->id, ['status' => $request->string('status')->toString()]);

        return $this->done('Leave decision recorded.');
    }

    public function assignTask(Request $request, Organization $organization, int $task, TaskAssignments $assignments, AuditTrail $audit): RedirectResponse
    {
        abort_unless(
            $this->access->hasPermission($request->user(), $organization, 'delivery.manage')
            || $this->access->hasPermission($request->user(), $organization, 'people.manage'),
            403,
        );
        $request->validate(['member_id' => ['required', 'integer', 'min:1']]);
        abort_unless($assignments->assign($organization->id, $task, $request->integer('member_id')), 404);
        $audit->record($organization, $this->actor($request), 'people.team.task_assigned', 'task', $task, ['member_id' => $request->integer('member_id')]);

        return $this->done('Task reassigned.');
    }

    private function saveMilestone(Request $request, Organization $organization, int $plan, ?int $task, OnboardingDesk $desk): RedirectResponse
    {
        $request->validate([
            'title' => ['nullable', 'string', 'max:140'],
            'assignee' => ['nullable', 'integer', 'min:1'],
            'due' => ['nullable', 'date'],
            'status' => ['required', 'in:'.implode(',', OnboardingDesk::STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $record = OnboardingPlan::query()->where('organization_id', $organization->id)->findOrFail($plan);
        $milestone = $task === null ? null : OnboardingTask::query()->where('plan_id', $record->id)->findOrFail($task);
        $actor = $this->actor($request);
        $manage = $record->owner_id === $actor->id || $this->access->hasPermission($request->user(), $organization, 'people.manage');
        $desk->saveTask($organization, $actor, $record, $milestone, $manage, [
            'title' => $request->filled('title') ? $request->string('title')->toString() : null,
            'assignee' => $request->filled('assignee') ? $request->integer('assignee') : null,
            'due' => $request->filled('due') ? $request->string('due')->toString() : null,
            'status' => $request->string('status')->toString(),
            'note' => $request->string('note')->toString(),
        ]);

        return $this->done($task === null ? 'Onboarding milestone added.' : 'Onboarding milestone updated.');
    }

    /** @return array{title: string, unit_id: int, location_id: int|null, closing: string|null, description: string, stages: list<string>, criteria: list<string>} */
    private function roleData(Request $request): array
    {
        $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'unit_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'closing' => ['nullable', 'date'],
            'description' => ['required', 'string', 'max:5000'],
            'stages' => ['required', 'string', 'max:3000'],
            'criteria' => ['required', 'string', 'max:3000'],
        ]);
        $lines = static fn (string $text): array => array_values(array_unique(array_filter(array_map('trim', explode("\n", $text)), static fn (string $l): bool => $l !== '')));
        $stages = $lines($request->string('stages')->toString());
        $criteria = $lines($request->string('criteria')->toString());
        if ($stages === [] || $criteria === [] || count($stages) > 30 || count($criteria) > 30) {
            throw ValidationException::withMessages(['stages' => 'Use one to 30 distinct stages and criteria.']);
        }

        return [
            'title' => $request->string('title')->trim()->toString(),
            'unit_id' => $request->integer('unit_id'),
            'location_id' => $request->filled('location_id') ? $request->integer('location_id') : null,
            'closing' => $request->filled('closing') ? $request->string('closing')->toString() : null,
            'description' => $request->string('description')->trim()->toString(),
            'stages' => array_map(static fn (string $s): string => mb_substr($s, 0, 96), $stages),
            'criteria' => array_map(static fn (string $s): string => mb_substr($s, 0, 160), $criteria),
        ];
    }

    private function application(Organization $organization, int $id): Application
    {
        return Application::query()->where('organization_id', $organization->id)->findOrFail($id);
    }

    private function authorizeManage(Request $request, Organization $organization): void
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'people.manage'), 403);
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
