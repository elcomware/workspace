<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Delivery\Actions\AddVersion;
use Modules\Delivery\Actions\ApproveCharter;
use Modules\Delivery\Actions\AssignProjectTeam;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\CreateTask;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Actions\PlanSprint;
use Modules\Delivery\Actions\UpdateProject;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\VersionComment;

/** Writes of the v11 delivery desk: projects, sprint board, versions and client review. */
final class DeliveryBoardController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function storeProject(Request $request, Organization $organization, CreateProject $action): RedirectResponse
    {
        $actor = $this->authorise($request, $organization);
        $request->validate([
            'team' => 'sometimes|array|max:250', 'team.*' => 'integer|distinct',
            'name' => ['required', 'string', 'max:180'],
            'account_id' => ['required', 'integer', 'min:1'],
            'manager_id' => ['required', 'integer', 'min:1'],
            'ends' => ['nullable', 'date'],
            'stage' => ['required', Rule::in(['Discover', 'Develop', 'Deploy'])],
            'description' => ['nullable', 'string', 'max:3000'],
        ]);

        $name = $request->string('name')->toString();
        $code = Str::upper(Str::limit((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)), 3, '')).'-'.str_pad((string) (Project::query()->where('organization_id', $organization->id)->count() + 1), 2, '0', STR_PAD_LEFT);
        while (Project::query()->where('organization_id', $organization->id)->where('code', $code)->exists()) {
            $code .= 'X';
        }
        $stage = $request->string('stage')->toString();

        $request->validate(['phases' => 'sometimes|array|min:1|max:50', 'phases.*' => 'required|string|max:96|distinct:ignore_case', 'template' => 'nullable|integer', 'start' => 'sometimes|date_format:Y-m-d', 'approve' => 'sometimes|boolean']);
        $project = DB::transaction(function () use ($request, $organization, $actor, $action, $code, $name, $stage) {
            $project = $action->handle($organization, $actor, [
                'account_id' => $request->integer('account_id'),
                'contract_id' => null,
                'code' => $code,
                'name' => $name,
                'manager_id' => $request->integer('manager_id'),
                'status' => $stage === 'Discover' ? 'planning' : 'active',
                'starts' => $request->input('start', Carbon::today()->toDateString()),
                ...($request->has('phases') ? ['phases' => array_values($request->input('phases'))] : []),
                'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
                'currency' => $organization->currency,
                'stage' => $stage,
                'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            ]);

            if ($request->has('team')) {
                app(AssignProjectTeam::class)->handle($project, array_values(array_map('intval', $request->input('team'))));
            }
            if ($request->filled('template')) {
                app(WriteRegister::class)->handle($organization, $project, $actor, ['apply' => $request->integer('template')]);
            }
            if ($request->boolean('approve')) {
                app(ApproveCharter::class)->handle($request, $organization, $actor, $project);
            }

            return $project;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Project created']);

        return redirect('/work/'.$organization->slug.'/delivery?project='.$project->id);
    }

    public function updateProject(Request $request, Organization $organization, Project $project, UpdateProject $action): RedirectResponse
    {
        $actor = $this->authorise($request, $organization, $project);
        if ($request->boolean('inline')) {
            $request->mergeIfMissing([
                'name' => $project->name, 'description' => $project->description,
                'account_id' => $project->account_id, 'manager_id' => $project->manager_id,
                'stage' => $project->stage, 'ends' => $project->ends?->toDateString(),
            ]);
            if ($request->integer('manager_id') !== $project->manager_id) {
                $request->mergeIfMissing(['team' => $project->members()->pluck('member_id')->all()]);
            }
        }
        $request->validate([
            'team' => 'sometimes|array|max:250', 'team.*' => 'integer|distinct',
            'name' => ['required', 'string', 'max:180'],
            'account_id' => ['required', 'integer', 'min:1'],
            'manager_id' => ['required', 'integer', 'min:1'],
            'ends' => ['nullable', 'date'],
            'stage' => ['required', Rule::in(UpdateProject::STAGES)],
            'description' => ['nullable', 'string', 'max:3000'],
        ]);

        DB::transaction(function () use ($request, $organization, $actor, $project, $action) {
            $action->handle($organization, $actor, $project, [
                'name' => $request->string('name')->toString(),
                'account_id' => $request->integer('account_id'),
                'manager_id' => $request->integer('manager_id'),
                'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
                'stage' => $request->string('stage')->toString(),
                'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            ]);

            if ($request->has('team')) {
                app(AssignProjectTeam::class)->handle($project, array_values(array_map('intval', $request->input('team'))));
            }
        });
        if (! $request->boolean('inline')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $request->string('stage')->toString() === 'Complete' && $request->boolean('handover') ? 'Project handed over' : 'Project updated']);
        }

        return back();
    }

    public function clientAccess(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $actor = $this->authorise($request, $organization, $project);
        $request->validate(['open' => ['required', 'boolean']]);
        $open = $request->boolean('open');
        $project->forceFill(['client_access' => $open])->save();
        $this->audit->record($organization, $actor, 'delivery.project.client_access', 'project', $project->id, ['open' => $open]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $open ? 'Client preview enabled' : 'Client preview closed']);

        return back();
    }

    public function assignLeads(Request $request, Organization $organization): RedirectResponse
    {
        $actor = $this->authorise($request, $organization);
        $request->validate(['projects' => ['required', 'array', 'min:1'], 'projects.*' => ['integer', 'min:1']]);

        $ids = array_map('intval', (array) $request->input('projects'));
        Project::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->update(['manager_id' => $actor->id]);
        $this->audit->record($organization, $actor, 'delivery.project.leads_assigned', 'project', null, ['projects' => $ids]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Project leads updated']);

        return back();
    }

    public function storeTask(Request $request, Organization $organization, Project $project, CreateTask $create, UpdateTask $update): RedirectResponse
    {
        $actor = $this->authorise($request, $organization, $project);
        $data = $this->taskInput($request);

        DB::transaction(function () use ($organization, $actor, $project, $create, $update, $data): void {
            $column = UpdateTask::column($project, $data['lane']);
            if ($data['lane'] === 'Done' && trim((string) $data['blocked']) !== '') {
                throw ValidationException::withMessages(['lane' => 'Clear the blocker before completing this task.']);
            }
            $task = $create->handle($organization, $actor, $project, [
                'column_id' => $column->id,
                'phase_id' => null,
                'title' => $data['title'],
                'description' => $data['description'],
                'assignee_id' => $data['assignee_id'],
                'priority' => UpdateTask::PRIORITIES[$data['priority']] ?? 3,
                'points' => $data['points'],
                'starts' => null,
                'ends' => $data['ends'],
            ]);
            $update->handle($organization, $actor, $task, ['sprint' => $data['sprint'], 'blocked' => $data['blocked'], 'lane' => EnsureStandardLanes::laneFor($column->name) ?? 'To do']);

        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Task added to '.$project->name]);

        return back();
    }

    public function updateTask(Request $request, Organization $organization, Task $task, UpdateTask $action): RedirectResponse
    {
        abort_unless($task->organization_id === $organization->id, 404);
        $actor = $this->authorise($request, $organization);

        if ($request->has('title')) {
            $action->handle($organization, $actor, $task, $this->taskInput($request));
            $message = 'Task updated';
        } else {
            $request->validate([
                'lane' => ['sometimes', Rule::in(EnsureStandardLanes::LANES)],
                'assignee_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ]);
            $fields = [];
            if ($request->has('lane')) {
                $fields['lane'] = $request->string('lane')->toString();
            }
            if ($request->exists('assignee_id')) {
                $fields['assignee_id'] = $request->filled('assignee_id') ? $request->integer('assignee_id') : null;
            }
            DB::transaction(function () use ($organization, $actor, $task, $fields, $action): void {
                if ($fields !== [] && ($fields['lane'] ?? null) !== null && $task->sprint_id === null && $fields['lane'] !== 'Backlog') {
                    $active = $task->project()->firstOrFail()->sprints()->where('status', 'active')->first();
                    if ($active !== null) {
                        $task->forceFill(['sprint_id' => $active->id])->save();
                    }
                }
                $action->handle($organization, $actor, $task, $fields);
            });
            $message = isset($fields['lane']) ? 'Moved task to '.$fields['lane'] : 'Assignment updated';
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function planSprint(Request $request, Organization $organization, Project $project, PlanSprint $action): RedirectResponse
    {
        $actor = $this->authorise($request, $organization, $project);
        $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'goal' => ['required', 'string', 'max:450'],
            'tasks' => ['array'],
            'tasks.*' => ['integer', 'min:1'],
        ]);

        $name = trim($request->string('name')->toString());
        $action->handle($organization, $actor, $project, $name, $request->string('goal')->toString(), array_values(array_map('intval', (array) $request->input('tasks', []))));

        Inertia::flash('toast', ['type' => 'success', 'message' => $name.' is now active']);

        return redirect('/work/'.$organization->slug.'/delivery?view=board&project='.$project->id);
    }

    public function storeVersion(Request $request, Organization $organization, Project $project, AddVersion $action): RedirectResponse
    {
        $actor = $this->authorise($request, $organization, $project);
        $request->validate([
            'title' => ['required', 'string', 'max:110'],
            'url' => ['nullable', 'string', 'max:1200', 'regex:#^(https?://|/(?!/))#i'],
            'description' => ['nullable', 'string', 'max:3000', 'required_without:url'],
            'shared' => ['sometimes', 'boolean'],
        ], ['url.regex' => 'Enter a full https:// link or a local path beginning with /.', 'description.required_without' => 'Add a description or a link to the deliverable.']);

        $shared = $request->boolean('shared');
        $action->handle($organization, $actor, $project, $request->string('title')->toString(), $request->input('url'), $request->input('description'), $shared);

        Inertia::flash('toast', ['type' => 'success', 'message' => $shared ? 'Version shared in client preview' : 'Version saved privately']);

        return back();
    }

    public function shareVersion(Request $request, Organization $organization, DeliverableVersion $version): RedirectResponse
    {
        abort_unless($version->organization_id === $organization->id, 404);
        $actor = $this->authorise($request, $organization);
        $shared = $version->published_at === null;
        if ($shared && $version->file_id && ! app(MediaAssets::class)->availableForClient($organization->id, $version->deliverable->project_id, $version->file_id)) {
            throw ValidationException::withMessages(['file' => 'Select a client-facing file outside the Internal folder.']);
        }
        $version->forceFill(['published_at' => $shared ? now() : null])->save();
        Deliverable::query()->whereKey($version->deliverable_id)->where('status', 'draft')->update(['status' => $shared ? 'in_review' : 'draft']);
        $this->audit->record($organization, $actor, 'delivery.deliverable_version.shared', 'deliverable_version', $version->id, ['shared' => $shared]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $shared ? 'Version marked as shared' : 'Version hidden from client']);

        return back();
    }

    public function commentVersion(Request $request, Organization $organization, DeliverableVersion $version, MemberDirectory $members): RedirectResponse
    {
        abort_unless($version->organization_id === $organization->id, 404);
        $actor = $this->authorise($request, $organization);
        $request->validate(['body' => ['required', 'string', 'max:1800']]);

        VersionComment::create([
            'organization_id' => $organization->id,
            'version_id' => $version->id,
            'author' => $members->displayNames($organization->id)[$actor->id] ?? 'Project team',
            'from_client' => false,
            'body' => trim($request->string('body')->toString()),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Comment posted']);

        return back();
    }

    /**
     * @return array{title: string, description: string|null, assignee_id: int|null, lane: string, ends: string|null, sprint: string, blocked: string|null, priority: string, points: int}
     */
    private function taskInput(Request $request): array
    {
        $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2400'],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'lane' => ['required', Rule::in(EnsureStandardLanes::LANES)],
            'ends' => ['nullable', 'date'],
            'sprint' => ['nullable', 'string', 'max:60'],
            'blocked' => ['nullable', 'string', 'max:300'],
            'priority' => ['required', Rule::in(array_keys(UpdateTask::PRIORITIES))],
            'points' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        return [
            'title' => $request->string('title')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            'assignee_id' => $request->filled('assignee_id') ? $request->integer('assignee_id') : null,
            'lane' => $request->string('lane')->toString(),
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
            'sprint' => $request->string('sprint')->toString(),
            'blocked' => $request->filled('blocked') ? $request->string('blocked')->toString() : null,
            'priority' => $request->string('priority')->toString(),
            'points' => $request->integer('points'),
        ];
    }

    private function authorise(Request $request, Organization $organization, ?Project $project = null): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        abort_if($project !== null && $project->organization_id !== $organization->id, 404);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }
}
