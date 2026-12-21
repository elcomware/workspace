<?php

namespace Modules\Delivery\Services;

use App\Contracts\Access\MemberDirectory;
use App\Support\TableQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

final class RegisterPage
{
    /** @return array{ids:list<string>,totals:Collection<array-key,mixed>,heat:array<string,int>,high:int,server:array<string,mixed>} */
    public function forProject(Project $project): array
    {
        $base = DB::table('delivery_records')->where('project_id', $project->id)->where('kind', '!=', 'Process');
        $counts = (clone $base)->groupBy('kind')->selectRaw('kind,count(*) as total')->pluck('total', 'kind');
        $kind = (string) request()->string('kind', 'Risk');
        $base->where('kind', $kind);
        $heat = [];
        $high = 0;
        $risk = $kind === 'Risk';
        $y = $risk ? 'probability' : 'power';
        $x = $risk ? 'impact' : 'interest';
        if ($risk || $kind === 'Stakeholder') {
            foreach ((clone $base)->select(['data', 'status'])->cursor() as $r) {
                $data = json_decode($r->data, true);
                $a = (int) ($data[$y] ?? 0);
                $b = (int) ($data[$x] ?? 0);
                $key = "$a-$b";
                $heat[$key] = ($heat[$key] ?? 0) + 1;
                if ($a * $b >= 15 && ! in_array($r->status, ['Closed', 'Done'], true)) {
                    $high++;
                }
            }
        }
        $cell = (string) request()->string('cell');
        if (preg_match('/^([1-5])-([1-5])$/', $cell, $parts)) {
            $base->where("data->$y", $parts[1])->where("data->$x", $parts[2]);
        }
        $index = $base->select(['id', 'title', 'status', 'summary', 'updated_at', 'data->owner as owner_id', 'data->review as review', 'data->strategy as strategy'])
            ->selectRaw("coalesce(process,'—') as process, case when shared then 'Shared' else 'Internal' end as shared,cast(revision as text) as version");
        $index = DB::query()->fromSub($index, 'entry')->select('entry.*');
        TableQuery::label($index, 'owner_id', 'owner', app(MemberDirectory::class)->displayNames($project->organization_id), 'Unassigned');
        $page = TableQuery::page($index, ['title', 'status', 'strategy', 'review', 'shared', 'process', 'owner', 'version'], ['status', 'strategy', 'owner', 'shared', 'process'], 'updated_at desc, id desc', ['summary'], (string) request()->string('record'));

        return ['totals' => $counts, 'heat' => $heat, 'high' => $high, 'server' => $page['state'], 'ids' => $page['ids']];
    }
}
