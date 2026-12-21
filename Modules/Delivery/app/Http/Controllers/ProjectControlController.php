<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ApprovalDecisions;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Actions\AddTaskDependency;
use Modules\Delivery\Actions\ApproveCharter;
use Modules\Delivery\Actions\RaiseChangeRequest;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\LegacyControls;

final class ProjectControlController
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit) {}

    public function __invoke(Request $request, Organization $organization, Project $project, string $operation): RedirectResponse
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        DB::transaction(function () use ($request, $organization, $actor, $project, $operation): void {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($locked->stage === 'Complete') {
                throw ValidationException::withMessages(['project' => 'This project is complete.']);
            }
            $this->apply($request, $organization, $actor, $locked, $operation);
            $this->audit->record($organization, $actor, 'delivery.control.'.$operation, 'project', $project->id);
        });

        return back();
    }

    private function apply(Request $r, Organization $org, Membership $actor, Project $project, string $operation): void
    {
        $scope = ['organization_id' => $org->id, 'project_id' => $project->id];
        $table = static fn (string $name) => DB::table($name)->where($scope);
        $owner = ['required', 'integer', Rule::exists('memberships', 'id')->where('organization_id', $org->id)->where('status', 'active')];
        $id = 'required|integer|min:1';
        $date = 'required|date_format:Y-m-d';
        $text = 'required|string|max:1200';
        switch ($operation) {
            case 'allocation':
                $r->validate(['phase' => 'required|integer', 'category' => 'required|string|max:60', 'amount' => 'required|numeric|min:0|max:1000000000000']);
                $phase = $project->phases()->findOrFail($r->integer('phase'));
                $lines = json_decode($phase->getAttribute('allocations') ?? '{}', true);
                if ($r->boolean('total')) {
                    $sum = array_sum($lines);
                    $total = $r->float('amount');
                    if ($sum > 0) {
                        $lines = array_map(fn ($n) => round($n * $total / $sum, 2), $lines);
                        $lines[array_key_first($lines)] += round($total - array_sum($lines), 2);
                    } else {
                        $lines = ['General' => $total];
                    }
                } else {
                    $lines[(string) $r->string('category')] = $r->float('amount');
                }
                $phase->forceFill(['allocations' => json_encode($lines, JSON_THROW_ON_ERROR)])->save();
                break;
            case 'baseline':
                app(ApproveCharter::class)->handle($r, $org, $actor, $project);
                break;
            case 'schedule':
                $r->validate(['id' => $id, 'start' => $date, 'end' => $date.'|after_or_equal:start', 'pred' => 'nullable|integer|min:1']);
                $task = $project->tasks()->findOrFail($r->integer('id'));
                $old = $task->dependencies()->oldest('id')->first();
                $pred = $r->integer('pred');
                if ($old?->predecessor_id !== $pred) {
                    $old?->delete();
                    if ($pred) {
                        app(AddTaskDependency::class)->handle($org, $actor, $task, $pred);
                    }
                }
                $task->forceFill(['starts' => $r->input('start'), 'ends' => $r->input('end')])->save();
                break;
            case 'assign':
            case 'sprint':
                $r->validate(['ids' => 'required|array|max:500', 'ids.*' => $id.'|distinct']);
                $tasks = $project->tasks()->whereIn('id', $r->array('ids'));
                abort_if($tasks->count() !== count($r->array('ids')), 404);
                if ($operation === 'assign') {
                    $tasks->update(['assignee_id' => $actor->id]);
                } else {
                    $tasks->update(['sprint_id' => $project->sprints()->where('status', 'active')->firstOrFail()->id]);
                }
                break;
            case 'milestone':
                $r->validate(['name' => 'required|string|max:150', 'due' => $date, 'owner' => $owner]);
                DB::table('project_milestones')->insert($scope + ['name' => $r->input('name'), 'due_on' => $r->input('due'), 'owner_id' => $r->integer('owner')]);
                break;
            case 'milestone-visibility':
                $r->validate(['id' => $id, 'shared' => 'required|boolean']);
                abort_unless($table('project_milestones')->where('id', $r->integer('id'))->update(['shared' => $r->boolean('shared'), 'updated_at' => now()]) > 0, 404);
                break;
            case 'toggle':
                $r->validate(['id' => $id, 'done' => 'required|boolean']);
                abort_unless($table('project_milestones')->where('id', $r->integer('id'))->update(['done_at' => $r->boolean('done') ? now() : null, 'updated_at' => now()]) > 0, 404);
                break;
            case 'log':
                $r->validate(['title' => 'required|string|max:250', 'day' => $date.'|before_or_equal:today', 'actual' => 'required|numeric|between:0,1000000000000', 'tested' => 'required|integer|between:0,10000000', 'passed' => 'required|integer|min:0|lte:tested']);
                if (! $r->float('actual') && ! $r->integer('tested')) {
                    throw ValidationException::withMessages(['actual' => 'Enter a cost or checks run.']);
                }
                DB::table('project_delivery_logs')->insert($scope + ['logged_on' => $r->input('day'), 'title' => $r->input('title'), 'cost' => $r->float('actual'), 'checks_run' => $r->integer('tested'), 'checks_passed' => $r->integer('passed'), 'member_id' => $actor->id]);
                break;
            case 'risk':
                $r->validate(['id' => 'nullable|integer|min:1', 'title' => 'required|string|max:220', 'owner' => $owner, 'chance' => 'required|integer|between:1,5', 'impact' => 'required|integer|between:1,5', 'response' => $text, 'issue' => 'required|boolean', 'due' => $date, 'status' => 'required|in:Open,Mitigated,Closed']);
                $values = ['description' => $r->input('title'), 'likelihood' => $r->boolean('issue') ? 5 : $r->integer('chance'), 'impact' => $r->integer('impact'), 'owner_id' => $r->integer('owner'), 'response' => $r->input('response'), 'status' => strtolower((string) $r->string('status')), 'review_on' => $r->input('due'), 'is_issue' => $r->boolean('issue'), 'updated_at' => now()];
                if ($r->filled('id')) {
                    abort_unless($table('project_risks')->where('id', $r->integer('id'))->update($values) > 0, 404);
                } else {
                    DB::table('project_risks')->insert($scope + $values);
                }
                break;
            case 'cell':
                $r->validate(['id' => ['required', 'regex:/^\d-[0-4]$/'], 'owner' => $owner, 'state' => 'required|in:Planned,In progress,Verified,Not applicable', 'evidence' => $text]);
                DB::table('project_control_cells')->updateOrInsert($scope + ['cell_key' => $r->input('id')], ['owner_id' => $r->integer('owner'), 'state' => $r->input('state'), 'evidence' => $r->input('evidence'), 'updated_by' => $actor->id, 'updated_at' => now()]);
                break;
            case 'change':
                $r->validate(['reason' => $text, 'days' => 'required|integer|between:-3650,3650', 'budget' => 'required|numeric|between:-1000000000000,1000000000000']);
                if (! $table('project_charters')->exists()) {
                    throw ValidationException::withMessages(['change' => 'Record a baseline first.']);
                }
                app(RaiseChangeRequest::class)->handle($org, $actor, $project, ['details' => (string) $r->string('reason'), 'days_delta' => $r->integer('days'), 'cost_delta' => $r->float('budget')]);
                break;
            case 'decide':
                $r->validate(['id' => $id, 'approve' => 'required|boolean']);
                $change = $table('change_requests')->where('id', $r->integer('id'))->whereNull('decision')->firstOrFail();
                $approve = $r->boolean('approve');
                app(WriteRegister::class)->sponsorDecision($project->id, (int) $change->id, $actor->id, $approve);
                if ($approve) {
                    $approved = $table('change_requests')->where('decision', 'Approved');
                    $baseline = $project->baselines()->whereKey($table('project_charters')->value('baseline_id'))->firstOrFail();
                    $due = $baseline->target_finish->copy()->addDays((int) $approved->sum('days_delta') + (int) $change->days_delta);
                    if ($due->lt($project->starts) || (float) $baseline->budget + (float) $approved->sum('cost_delta') + (float) $change->cost_delta < 0) {
                        throw ValidationException::withMessages(['change' => 'Invalid revised budget or duration.']);
                    }
                    $project->forceFill(['ends' => $due])->save();
                }
                app(ApprovalDecisions::class)->decide($org, $actor, (int) $change->approval_id, $approve);
                $table('change_requests')->where('id', $change->id)->update(['decision' => $approve ? 'Approved' : 'Declined', 'decided_at' => now(), 'decided_by' => $actor->id]);
                break;
            case 'review':
                $r->validate(['name' => 'required|string|max:80', 'goal' => 'required|string|max:180', 'learn' => $text, 'action' => $text, 'move' => 'required|boolean']);
                $current = $project->sprints()->where('status', 'active')->firstOrFail();
                $name = (string) $r->string('name');
                foreach ($project->sprints as $sprint) {
                    if (strcasecmp(ResolveSprint::nameOf($sprint), $name) === 0) {
                        throw ValidationException::withMessages(['name' => 'Give the next sprint a new name.']);
                    }
                }
                $tasks = $project->tasks()->where('sprint_id', $current->id);
                if (! $tasks->exists()) {
                    throw ValidationException::withMessages(['review' => 'There are no tasks in this sprint.']);
                }
                DB::table('sprint_retrospectives')->insert($scope + ['sprint_name' => ResolveSprint::nameOf($current), 'goal' => $current->goal ?? '', 'closed_at' => now(), 'committed_points' => $tasks->sum('points'), 'completed_points' => (clone $tasks)->whereNotNull('done_at')->sum('points'), 'learned' => $r->input('learn'), 'improvement' => $r->input('action'), 'recorded_by' => $actor->id]);
                $current->forceFill(['status' => 'closed'])->save();
                $next = app(ResolveSprint::class)->handle($project, $name) ?? throw new \LogicException('Missing sprint');
                $next->forceFill(['status' => 'active', 'goal' => $r->input('goal')])->save();
                $tasks->whereNull('done_at')->update($r->boolean('move') ? ['sprint_id' => $next->id] : ['sprint_id' => null, 'column_id' => UpdateTask::column($project, 'Backlog')->id]);
                break;
            case 'close':
                $r->validate(['recipient' => 'required|string|max:200', 'handover' => $text, 'lessons' => $text]);
                $baseline = $project->baselines()->whereKey($table('project_charters')->value('baseline_id'))->first();
                $checks = $table('project_delivery_logs');
                $tested = (int) $checks->sum('checks_run');
                $gates = $table('phase_gates')->orderByDesc('revision')->get()->unique('phase_id');
                if ($gates->contains(fn ($gate) => ! str_starts_with((string) $gate->decision, 'Go') || ($gate->approval && $gate->response !== 'Approved'))) {
                    throw ValidationException::withMessages(['close' => 'Clear gate decisions and required client approvals before handover.']);
                }
                $unfinished = DB::table('delivery_records')->where('project_id', $project->id)->whereIn('kind', ['Risk', 'Issue', 'Process'])->whereIn('status', ['Open', 'In progress', 'Not started'])->get();
                foreach ($unfinished as $record) {
                    $details = json_decode($record->data);
                    if ($record->kind !== 'Risk' || (int) ($details->probability ?? 0) * (int) ($details->impact ?? 0) >= 15) {
                        throw ValidationException::withMessages(['close' => 'Resolve open issues, high risks and applicable processes first.']);
                    }
                }
                if (! $baseline || ! $tested || (int) $checks->sum('checks_passed') * 100 < $tested * (float) $baseline->quality_target ||
                    $project->tasks()->whereNull('done_at')->exists() ||
                    $project->deliverables()->whereHas('versions', fn ($q) => $q->whereNotNull('published_at')->where('review_status', '!=', 'approved'))->exists() ||
                    $table('project_milestones')->whereNull('done_at')->exists() ||
                    $table('change_requests')->whereNull('decision')->exists() ||
                    LegacyControls::blocksHandover($org->id, $project->id)) {
                    throw ValidationException::withMessages(['close' => 'Complete all handover checks first.']);
                }
                DB::table('project_closures')->insert($scope + ['closed_on' => today(), 'closed_by' => $actor->id] + $r->only('recipient', 'handover', 'lessons'));
                $project->forceFill(['stage' => 'Complete', 'status' => 'completed'])->save();
                break;
            default:abort(404);
        }
    }
}
