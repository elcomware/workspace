<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Actions\PlanSprint;
use Modules\Delivery\Actions\RescheduleTasks;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;

final class WorkController
{
    public function __invoke(Request $request, Organization $organization, Project $project, AccessControl $access, AuditTrail $audit, MediaSelections $media, PlanSprint $plan): RedirectResponse
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        DB::transaction(function () use ($actor, $organization, $project, $audit, $request, $media, $plan) {
            $project = $project->newQuery()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($request->has('publish')) {
                $data = $request->validate(['title' => 'required|string|max:160', 'summary' => 'required|string|max:1000', 'body' => 'nullable|string|max:24000', 'scheduled' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'versions' => 'sometimes|array|max:25', 'versions.*' => 'integer']);
                $versions = $data['versions'] ?? [];
                $allowed = array_column(app(ClientProjects::class)->sharedVersions($organization->id, $project->id), 'id');
                if (array_diff($versions, $allowed)) {
                    throw ValidationException::withMessages(['versions' => 'Choose files already shared with this client.']);
                }
                DB::table('project_client_posts')->insert(['project_id' => $project->id, 'author_id' => $actor->id, 'title' => $data['title'], 'summary' => $data['summary'], 'body' => $data['body'] ?? null, 'versions' => json_encode($versions), 'publish_at' => $data['scheduled'] ?? now()]);
                $audit->record($organization, $actor, 'delivery.client.post', 'project', $project->id, []);

                return;
            }
            if ($request->has('move')) {
                $request->validate(['move' => 'required|string', 'undo' => 'sometimes|boolean']);
                app(RescheduleTasks::class)->apply($organization, $actor, $project, (string) $request->string('move'), $request->boolean('undo'));

                return;
            }
            if ($request->has('patch')) {
                $data = $request->validate([
                    'task' => 'required|integer',
                    'patch' => 'required|array:title,description,blocked,priority,lane,assignee_id,points,sprint|size:1',
                    'patch.title' => 'sometimes|required|string|max:180',
                    'patch.description' => 'nullable|string|max:2400',
                    'patch.blocked' => 'nullable|string|max:300',
                    'patch.priority' => ['sometimes', 'required', Rule::in(array_keys(UpdateTask::PRIORITIES))],
                    'before' => 'sometimes|nullable|integer',
                    'patch.lane' => ['sometimes', 'required', Rule::in(EnsureStandardLanes::LANES)],
                    'patch.assignee_id' => 'nullable|integer|min:1',
                    'patch.points' => 'sometimes|required|integer|between:0,100',
                    'patch.sprint' => 'nullable|string|max:60',
                ]);
                $task = $project->tasks()->whereKey($data['task'])->lockForUpdate()->firstOrFail();
                $fields = $data['patch'];
                if (array_key_exists('sprint', $fields)) {
                    $fields['sprint'] = (string) $fields['sprint'];
                }
                if (isset($fields['points'])) {
                    $fields['points'] = (int) $fields['points'];
                }
                if (isset($fields['assignee_id'])) {
                    $fields['assignee_id'] = (int) $fields['assignee_id'];
                }
                app(UpdateTask::class)->handle($organization, $actor, $task, $fields);
                if (isset($fields['lane']) && array_key_exists('before', $data)) {
                    $others = $project->tasks()->where('column_id', $task->column_id)->whereKeyNot($task->id)->orderBy('id')->lockForUpdate()->get();
                    $index = $data['before'] === null ? $others->count() : $others->search(fn ($row) => $row->id === (int) $data['before']);
                    if ($index === false) {
                        throw ValidationException::withMessages(['before' => 'The board changed. Try the move again.']);
                    }
                    $others->splice($index, 0, [$task]);
                    foreach ($others as $i => $row) {
                        if ($row->position !== $i + 1) {
                            $row->forceFill(['position' => $i + 1])->save();
                        }
                    }
                }

                return;
            }
            if ($request->has('limit')) {
                $request->validate(['lane' => 'required|string', 'limit' => 'nullable|integer|min:1|max:999']);
                $column = UpdateTask::column($project, $request->string('lane')->toString());
                $column->update(['wip_limit' => $request->input('limit')]);
                $audit->record($organization, $actor, 'delivery.column.limit', 'board_column', $column->id, ['limit' => $column->wip_limit]);

                return;
            }
            if ($request->has('iteration')) {
                $request->validate(['iteration' => 'required|integer', 'goal' => 'sometimes|required|string|max:450', 'capacity' => 'sometimes|required|integer|min:0|max:10000', 'notes' => 'nullable|string|max:5000']);
                $sprint = $project->sprints()->whereKey($request->integer('iteration'))->lockForUpdate()->firstOrFail();
                $details = $sprint->work_details ?? [];
                if ($request->has('goal')) {
                    $sprint->goal = $request->string('goal')->toString();
                }
                if ($request->has('capacity')) {
                    $details['capacity'] = $request->integer('capacity');
                }
                if ($request->has('notes')) {
                    $details['notes'] = $request->string('notes')->toString();
                }
                $sprint->work_details = $details;
                $sprint->save();
                $audit->record($organization, $actor, 'delivery.sprint.updated', 'sprint', $sprint->id, ['fields' => array_keys($request->only('goal', 'capacity', 'notes'))]);

                return;
            }
            if ($request->has('capacity')) {
                $data = $request->validate(['capacity' => 'required|integer|min:0|max:10000', 'notes' => 'nullable|string|max:5000', 'name' => 'required|string|max:60', 'goal' => 'required|string|max:450', 'tasks' => 'sometimes|array', 'tasks.*' => 'integer']);
                $sprint = $plan->handle($organization, $actor, $project, $data['name'], $data['goal'], array_values(array_map('intval', $data['tasks'] ?? [])));
                $sprint->forceFill(['work_details' => ['capacity' => $request->integer('capacity'), 'notes' => $data['notes'] ?? '']])->save();

                return;
            }
            $data = $request->validate(['task' => 'required|integer', 'fixed' => 'sometimes|boolean', 'start' => 'required_with:end|date_format:Y-m-d', 'end' => 'required_with:start|date_format:Y-m-d|after_or_equal:start', 'phase' => 'nullable|integer', 'checklist' => 'sometimes|array|max:100', 'checklist.*' => 'array:text,done', 'checklist.*.text' => 'required|string|max:250', 'checklist.*.done' => 'required|boolean', 'comment' => 'nullable|string|max:3000', 'file' => 'sometimes|integer', 'unlink' => 'sometimes|integer']);
            $task = $project->tasks()->whereKey($data['task'])->lockForUpdate()->firstOrFail();
            $details = $task->work_details ?? [];
            if (isset($data['fixed'])) {
                $details['fixed'] = $request->boolean('fixed');
            }
            if (isset($data['start']) && ($task->work_details['fixed'] ?? false)) {
                throw ValidationException::withMessages(['start' => 'Release the date constraint before editing.']);
            }
            if (isset($data['start'])) {
                $details['baseline'] ??= [$task->starts?->toDateString() ?? $task->ends?->toDateString() ?? $data['start'], $task->ends?->toDateString() ?? $data['end']];
                $task->starts = Carbon::parse($data['start']);
                $task->ends = Carbon::parse($data['end']);
            }
            if (array_key_exists('phase', $data)) {
                $task->phase_id = $data['phase'] === null ? null : $project->phases()->whereKey($data['phase'])->firstOrFail()->id;
            }
            if (isset($data['checklist'])) {
                $details['checklist'] = array_values($data['checklist']);
            }
            if (isset($data['unlink'])) {
                $task->dependencies()->where('predecessor_id', $data['unlink'])->delete();
            }
            if (isset($data['file'])) {
                $file = $media->resolve($actor, DeliveryMediaSpaces::definitionFor($project)->key, $data['file'], false);
                $details['files']['item'.$file['id']] = $file;
                $media->sync($actor, 'task', $task->id, 'work', array_map(fn ($f) => $f['version_id'], $details['files']));
            }
            $fields = array_keys($data);
            $details['history'][] = ['by' => (string) $actor->id, 'at' => today()->toDateString(), 'message' => $data['comment'] ?? 'Updated '.implode(', ', array_slice($fields, 1))];
            $task->work_details = $details;
            $task->save();
            $audit->record($organization, $actor, 'delivery.task.details', 'task', $task->id, ['fields' => $fields]);
        });

        return back();
    }
}
