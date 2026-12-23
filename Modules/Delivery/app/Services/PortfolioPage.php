<?php

namespace Modules\Delivery\Services;

use App\Models\Membership;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;

final class PortfolioPage
{
    /**
     * @param  array<int,string>  $names
     * @param  array<int,string>  $clients
     * @return array{ids:list<string>,state:array<string,mixed>,summary:object}
     */
    public function forMember(Membership $member, array $names, array $clients, string $default): array
    {
        $org = $member->organization_id;
        $tasks = DB::table('tasks')->where('organization_id', $org)->groupBy('project_id')
            ->select('project_id')
            ->selectRaw("max(case when done_at is null and coalesce(blocked,'') <> '' then 1 else 0 end) as blocked")
            ->selectRaw('max(case when done_at is null and ends < ? then 1 else 0 end) as late', [today()->toDateString()])
            ->selectRaw('max(case when assignee_id = ? then 1 else 0 end) as assigned', [$member->id]);
        $base = DB::table('projects as p')->where('p.organization_id', $org)
            ->leftJoinSub($tasks, 't', 't.project_id', '=', 'p.id');
        $summary = (clone $base)->selectRaw("count(*) as total,count(case when stage <> 'Complete' then 1 end) as active, count(case when client_access then 1 end) as shared, count(case when blocked=1 then 1 end) as blocked,count(case when late=1 then 1 end) as late")->firstOrFail();
        $stage = (string) request()->string('stage');
        if ($stage !== '') {
            $base->where('stage', $stage);
        }
        $filter = (string) request()->string('filter', $default);
        match ($filter) {
            'mine' => $base->where(fn ($q) => $q->where('p.manager_id', $member->id)->orWhere('t.assigned', 1)),
            'blocked' => $base->where('t.blocked', 1),
            'active' => $base->where('stage', '!=', 'Complete'),
            'late' => $base->where('t.late', 1),
            'shared' => $base->where('client_access', true),
            default => null,
        };
        $base->select(['p.id', 'p.name', 'p.code', 'p.stage'])->selectRaw('cast(p.ends as text) as due');
        TableQuery::label($base, 'p.manager_id', 'lead', $names, 'Unassigned');
        TableQuery::label($base, 'p.account_id', 'client', $clients, '');
        // The summary counted the same tenant projection before the outer
        // predicates. Give its total to the ordinary all-projects page only.
        $unfilteredTotal = $stage === '' && $filter === 'all' ? (int) $summary->total : null;
        $result = TableQuery::page(
            $base, ['name', 'stage', 'lead', 'due'], ['stage', 'lead'], 'id asc', ['client', 'code'],
            batchFacets: true,
            unfilteredTotal: $unfilteredTotal,
        );

        return ['summary' => $summary, 'state' => $result['state'], 'ids' => $result['ids']];
    }
}
