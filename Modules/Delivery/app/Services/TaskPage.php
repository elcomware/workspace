<?php

namespace Modules\Delivery\Services;

use App\Contracts\Access\MemberDirectory;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Models\Project;

final class TaskPage
{
    /** @return array{ids:list<string>,state:array<string,mixed>,counts:array<string,int>} */
    public function forProject(Project $project): array
    {
        $index = DB::table('tasks as t')->join('board_columns as c', 't.column_id', '=', 'c.id')
            ->leftJoin('project_phases as ph', 't.phase_id', '=', 'ph.id')
            ->where('t.organization_id', $project->organization_id)->where('t.project_id', $project->id)
            ->select(['t.id', 't.title', 't.description', 'ph.position as phase_position'])
            ->selectRaw("case when t.done_at is not null then 'Done' else c.name end as status,
 case when t.priority >= 4 then 'High' when t.priority=3 then 'Medium' else 'Low' end as priority,
 cast(t.ends as text) as due, cast(t.points as text) as points,ph.name as phase");
        TableQuery::label($index, 't.assignee_id', 'owner', app(MemberDirectory::class)->displayNames($project->organization_id), 'Unassigned');
        $sprints = [];
        foreach ($project->sprints as $sprint) {
            $sprints[$sprint->id] = ResolveSprint::nameOf($sprint);
        }
        TableQuery::label($index, 't.sprint_id', 'sprint', $sprints, 'Backlog');
        if (request()->filled('owner')) {
            $index->where('t.assignee_id', request()->integer('owner'));
        }
        if (request()->filled('iteration')) {
            $index->whereIn('t.sprint_id', array_keys($sprints, (string) request()->string('iteration'), true));
        }
        $order = match ((string) request()->string('group')) {
            'person' => 'owner, id','phase' => 'phase_position, id','sprint' => 'sprint, id',default => 'id'
        };

        return TableQuery::page($index, ['title', 'status', 'priority', 'due', 'owner', 'points'], ['status', 'owner', 'priority'], $order, ['description', 'phase', 'sprint'], (string) request()->string('task'));
    }
}
