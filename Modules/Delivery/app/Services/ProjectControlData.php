<?php

namespace Modules\Delivery\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

/**
 * The `control` Inertia prop for delivery?view=control (prototype ProjectControl plan).
 */
final class ProjectControlData
{
    /** @return array<string, mixed> */
    public function forProject(Organization $organization, Membership $membership, Project $project): array
    {
        $scope = ['organization_id' => $organization->id, 'project_id' => $project->id];
        $rows = static fn (string $table) => DB::table($table)->where($scope)->orderByDesc('id')->get();
        $plan = ['id' => (string) $project->id, 'projectId' => (string) $project->id, 'schedule' => [], 'cells' => [], 'changes' => [], 'milestones' => [], 'checks' => [], 'risks' => [], 'retrospectives' => []];
        $charter = DB::table('project_charters')->where($scope)->first();
        if ($charter && ($base = $project->baselines()->whereKey($charter->baseline_id)->first())) {
            $plan['baseline'] = ['start' => $charter->starts, 'finish' => $base->target_finish->toDateString(), 'sponsor' => $charter->sponsor, 'outcome' => $charter->outcome, 'acceptance' => $charter->acceptance, 'budget' => (float) $base->budget, 'rate' => (float) $charter->hourly_rate, 'hours' => (float) $charter->hours_per_point, 'daily' => (float) $charter->daily_hours, 'review' => (int) $charter->review_percent, 'quality' => (float) $base->quality_target, 'approved' => $charter->approved_at];
        }
        foreach ($project->tasks()->with('dependencies')->get() as $task) {
            if ($task->starts || $task->dependencies->isNotEmpty()) {
                $plan['schedule'][] = ['id' => (string) $task->id, 'start' => $task->starts?->toDateString() ?? $project->starts->toDateString(), 'predecessor' => (string) ($task->dependencies->first()->predecessor_id ?? '')];
            }
        }
        foreach ($rows('project_milestones')->reverse() as $m) {
            $plan['milestones'][] = ['id' => (string) $m->id, 'name' => $m->name, 'owner' => (string) $m->owner_id, 'due' => $m->due_on, 'done' => $m->done_at !== null, 'shared' => (bool) $m->shared];
        }
        foreach ($rows('project_delivery_logs') as $l) {
            $plan['checks'][] = ['id' => (string) $l->id, 'title' => $l->title, 'member' => (string) $l->member_id, 'day' => $l->logged_on, 'actual' => (float) $l->cost, 'tested' => (int) $l->checks_run, 'passed' => (int) $l->checks_passed];
        }
        foreach ($rows('project_control_cells') as $c) {
            $plan['cells'][] = ['id' => $c->cell_key, 'owner' => (string) $c->owner_id, 'state' => $c->state, 'evidence' => $c->evidence, 'by' => (string) $c->updated_by, 'at' => $c->updated_at];
        }
        foreach ($rows('project_risks') as $r) {
            $plan['risks'][] = ['id' => (string) $r->id, 'title' => $r->description, 'issue' => (bool) $r->is_issue, 'owner' => (string) $r->owner_id, 'status' => ucfirst($r->status), 'chance' => (int) $r->likelihood, 'impact' => (int) $r->impact, 'response' => $r->response, 'due' => $r->review_on ?? ''];
        }
        foreach ($rows('change_requests') as $change) {
            $plan['changes'][] = ['id' => (string) $change->id, 'reason' => $change->details, 'budget' => (float) $change->cost_delta, 'days' => (int) $change->days_delta, 'created' => $change->created_at, 'author' => (string) $change->raised_by, 'decision' => $change->decision ?? 'Pending', 'by' => (string) $change->decided_by, 'decided' => $change->decided_at ?? ''];
        }
        foreach ($rows('sprint_retrospectives') as $review) {
            $plan['retrospectives'][] = ['id' => (string) $review->id, 'name' => $review->sprint_name, 'goal' => $review->goal, 'at' => $review->closed_at, 'committed' => (int) $review->committed_points, 'completed' => (int) $review->completed_points, 'learn' => $review->learned, 'action' => $review->improvement];
        }
        if ($closure = DB::table('project_closures')->where($scope)->first()) {
            $plan['closure'] = ['date' => $closure->closed_on, 'by' => (string) $closure->closed_by, 'recipient' => $closure->recipient, 'handover' => $closure->handover, 'lessons' => $closure->lessons];
        }

        return $plan;
    }
}
