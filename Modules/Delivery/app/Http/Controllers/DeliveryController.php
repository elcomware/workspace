<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\AcceptedScope;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Delivery\Actions\AddTaskDependency;
use Modules\Delivery\Actions\CreateBaseline;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\CreateTask;
use Modules\Delivery\Actions\LogTimeEntry;
use Modules\Delivery\Actions\MoveTaskColumn;
use Modules\Delivery\Actions\PublishDeliverableVersion;
use Modules\Delivery\Actions\RaiseChangeRequest;
use Modules\Delivery\Actions\RecordForecast;
use Modules\Delivery\Actions\RecordProjectRisk;
use Modules\Delivery\Actions\UpsertControlReview;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectBaseline;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Services\ClientNews;
use Modules\Delivery\Services\DeliveryDashboardData;
use Modules\Delivery\Services\GateData;
use Modules\Delivery\Services\PortfolioData;
use Modules\Delivery\Services\ProjectControlData;
use Modules\Delivery\Services\RegisterData;
use Modules\Delivery\Services\WorkData;

final class DeliveryController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, DeliveryDashboardData $data, ProjectControlData $control, AcceptedScope $scope): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        $view = $request->string('view')->toString();
        $view = in_array($view, ['board', 'control', 'client', 'mine'], true) ? $view : 'projects';
        $projectId = $request->filled('project') ? $request->integer('project') : null;

        $dashboard = $data->read($organization, $membership, $view, $projectId);
        $props = $dashboard->props;
        $props['view'] = $view;
        $props['projectId'] = $projectId !== null ? (string) $projectId : '';

        if ($projectId || in_array($view, ['control', 'board', 'client'], true)) {
            $project = Project::query()
                ->where('organization_id', $organization->id)
                ->when($projectId !== null, fn ($q) => $q->whereKey($projectId), fn ($q) => $q->orderBy('id'))
                ->first();
            if ($project) {
                $projectId = $project->id;
                $props['projectId'] = (string) $projectId;
                if ($request->query('tab') === 'client' || $view === 'client') {
                    $props['news'] = app(ClientNews::class)->feed($organization->id, $projectId, true);
                }
                $props['gates'] = app(GateData::class)->forProject($project);
                $props['registers'] = app(RegisterData::class)->forProject($project);
                $props['work'] = app(WorkData::class)->forProject($project);
            }
            if ($project?->contract_id !== null) {
                $items = [];
                foreach ($scope->items($organization->id, $project->contract_id) as $item) {
                    $items[] = ['qty' => $item->quantity, 'price' => $item->unitPrice, 'label' => $item->label];
                }
                if ($items !== []) {
                    $props['accepted'] = ['items' => $items];
                }
            }
            $props['control'] = $project instanceof Project ? $control->forProject($organization, $membership, $project) : null;
        }

        $isPortfolioList = $projectId === null && $props['portfolioPage'] !== null;

        // Match the existing page's lookup against the actual visible
        // project rows, not a requested ID that may be absent or foreign.
        $visibleProjects = $props['projects'] ?? [];
        $component = $props['projectId'] !== '' && is_array($visibleProjects)
            && in_array($props['projectId'], array_column($visibleProjects, 'id'), true)
            ? 'delivery/project'
            : 'delivery/index';

        return Inertia::render($component, $props + app(PortfolioData::class)->forOrganization($organization, $projectId, $props['portfolioPage']['ids'] ?? null, $projectId !== null && $this->access->hasPermission($request->user(), $organization, 'finance.manage'), includeOutsidePage: false, pageProjects: $dashboard->portfolioProjects, includeRecordLinks: ! $isPortfolioList, includeTemplates: ! $isPortfolioList || ($request->query->has('new') && $props['canManage'] === true)));
    }

    public function storeProject(Request $request, Organization $organization, CreateProject $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);

        $request->validate([
            'account_id' => ['required', 'integer', 'min:1'],
            'contract_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:180'],
            'manager_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'max:24'],
            'starts' => ['required', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'account_id' => $request->integer('account_id'),
            'contract_id' => $request->filled('contract_id') ? $request->integer('contract_id') : null,
            'name' => $request->string('name')->toString(),
            'manager_id' => $request->integer('manager_id'),
            'status' => $request->string('status')->toString(),
            'starts' => $request->string('starts')->toString(),
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
            'currency' => $request->string('currency')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Project created.']);

        return back();
    }

    public function storeBaseline(Request $request, Organization $organization, Project $project, CreateBaseline $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($project->organization_id === $organization->id, 404);

        $request->validate([
            'budget' => ['required', 'numeric', 'min:0'],
            'target_finish' => ['required', 'date'],
            'quality_target' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $project, [
            'budget' => $request->string('budget')->toString(),
            'target_finish' => $request->string('target_finish')->toString(),
            'quality_target' => $request->string('quality_target')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Baseline revision saved.']);

        return back();
    }

    public function storeForecast(Request $request, Organization $organization, ProjectBaseline $baseline, RecordForecast $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($baseline->organization_id === $organization->id, 404);

        $request->validate([
            'measured_on' => ['required', 'date'],
            'estimated_cost' => ['required', 'numeric', 'min:0'],
            'estimated_finish' => ['required', 'date'],
            'quality_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'explanation' => ['required', 'string', 'max:5000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $baseline, [
            'measured_on' => $request->string('measured_on')->toString(),
            'estimated_cost' => $request->string('estimated_cost')->toString(),
            'estimated_finish' => $request->string('estimated_finish')->toString(),
            'quality_score' => $request->string('quality_score')->toString(),
            'explanation' => $request->string('explanation')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Forecast recorded.']);

        return back();
    }

    public function upsertControlReview(Request $request, Organization $organization, UpsertControlReview $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);

        $request->validate([
            'phase_id' => ['required', 'integer', 'min:1'],
            'domain_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:pending,green,amber,red'],
            'findings' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'phase_id' => $request->integer('phase_id'),
            'domain_id' => $request->integer('domain_id'),
            'status' => $request->string('status')->toString(),
            'findings' => $request->filled('findings') ? $request->string('findings')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Control review updated.']);

        return back();
    }

    public function storeTask(Request $request, Organization $organization, Project $project, CreateTask $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($project->organization_id === $organization->id, 404);

        $request->validate([
            'column_id' => ['required', 'integer', 'min:1'],
            'phase_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:220'],
            'description' => ['nullable', 'string', 'max:5000'],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'priority' => ['required', 'integer', 'min:1', 'max:5'],
            'points' => ['nullable', 'integer', 'min:0', 'max:100'],
            'starts' => ['nullable', 'date'],
            'ends' => ['nullable', 'date'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $project, [
            'column_id' => $request->integer('column_id'),
            'phase_id' => $request->filled('phase_id') ? $request->integer('phase_id') : null,
            'title' => $request->string('title')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            'assignee_id' => $request->filled('assignee_id') ? $request->integer('assignee_id') : null,
            'priority' => $request->integer('priority'),
            'points' => $request->filled('points') ? $request->integer('points') : null,
            'starts' => $request->filled('starts') ? $request->string('starts')->toString() : null,
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Task added.']);

        return back();
    }

    public function moveTask(Request $request, Organization $organization, Task $task, MoveTaskColumn $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($task->organization_id === $organization->id, 404);

        $request->validate(['column_id' => ['required', 'integer', 'min:1']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $task, $request->integer('column_id'));

        return back();
    }

    public function addDependency(Request $request, Organization $organization, Task $task, AddTaskDependency $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($task->organization_id === $organization->id, 404);

        $request->validate([
            'predecessor_id' => ['required', 'integer', 'min:1'],
            'lag_days' => ['nullable', 'integer'],
            'dependency_type' => ['nullable', 'string', 'in:FS,SS,FF,SF'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle(
            $organization,
            $actor,
            $task,
            $request->integer('predecessor_id'),
            $request->integer('lag_days', 0),
            $request->filled('dependency_type') ? $request->string('dependency_type')->toString() : 'FS',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Task dependency added.']);

        return back();
    }

    public function storeTimeEntry(Request $request, Organization $organization, Task $task, LogTimeEntry $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($task->organization_id === $organization->id, 404);

        $request->validate([
            'worked_on' => ['required', 'date'],
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'billable' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $task, [
            'worked_on' => $request->string('worked_on')->toString(),
            'minutes' => $request->integer('minutes'),
            'billable' => $request->boolean('billable', true),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Time logged.']);

        return back();
    }

    public function storeRisk(Request $request, Organization $organization, Project $project, RecordProjectRisk $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($project->organization_id === $organization->id, 404);

        $request->validate([
            'owner_id' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:5000'],
            'likelihood' => ['required', 'integer', 'min:1', 'max:5'],
            'impact' => ['required', 'integer', 'min:1', 'max:5'],
            'response' => ['required', 'string', 'max:5000'],
            'status' => ['required', 'string', 'max:24'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $project, [
            'owner_id' => $request->integer('owner_id'),
            'description' => $request->string('description')->toString(),
            'likelihood' => $request->integer('likelihood'),
            'impact' => $request->integer('impact'),
            'response' => $request->string('response')->toString(),
            'status' => $request->string('status')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Risk recorded.']);

        return back();
    }

    public function storeChangeRequest(Request $request, Organization $organization, Project $project, RaiseChangeRequest $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($project->organization_id === $organization->id, 404);

        $request->validate([
            'details' => ['required', 'string', 'max:5000'],
            'cost_delta' => ['required', 'numeric'],
            'days_delta' => ['required', 'integer'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $project, [
            'details' => $request->string('details')->toString(),
            'cost_delta' => $request->string('cost_delta')->toString(),
            'days_delta' => $request->integer('days_delta'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Change request submitted for approval.']);

        return back();
    }

    public function storeDeliverable(Request $request, Organization $organization, Project $project, CreateDeliverable $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($project->organization_id === $organization->id, 404);

        $request->validate([
            'output_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'due_on' => ['required', 'date'],
            'status' => ['required', 'string', 'max:24'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $project, [
            'output_id' => $request->filled('output_id') ? $request->integer('output_id') : null,
            'title' => $request->string('title')->toString(),
            'due_on' => $request->string('due_on')->toString(),
            'status' => $request->string('status')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deliverable created.']);

        return back();
    }

    public function publishVersion(Request $request, Organization $organization, Deliverable $deliverable, PublishDeliverableVersion $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_unless($deliverable->organization_id === $organization->id, 404);

        $request->validate(['file_id' => ['required', 'integer', 'min:1']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $deliverable, $request->integer('file_id'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deliverable version published.']);

        return back();
    }
}
