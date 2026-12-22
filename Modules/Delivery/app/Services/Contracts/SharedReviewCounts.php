<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\ClientReviews;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\DeliverableVersion;

final class SharedReviewCounts implements ClientReviews
{
    /** @param list<int> $projects
     * @return array<int,int> */
    public function pending(int $organizationId, array $projects): array
    {
        $counts = [];
        $rows = DeliverableVersion::query()
            ->join('deliverables', 'deliverables.id', '=', 'deliverable_versions.deliverable_id')
            ->where('deliverables.organization_id', $organizationId)
            ->where('deliverable_versions.organization_id', $organizationId)
            ->whereIn('deliverables.project_id', $projects)
            ->whereNotNull('deliverable_versions.published_at')
            ->where('deliverable_versions.review_status', 'pending')
            ->groupBy('deliverables.project_id')
            ->selectRaw('deliverables.project_id, count(*) as total')
            ->toBase()->get();
        foreach ($rows as $row) {
            $counts[(int) $row->project_id] = (int) $row->total;
        }

        return $counts;
    }

    /** @param list<int> $projects
     * @return array<int,list<array{title:string,url:string}>> */
    public function decisions(int $organizationId, array $projects): array
    {
        $db = DB::class;
        $ids = $db::table('projects')->where('organization_id', $organizationId)->where('client_access', true)->whereIn('id', $projects)->pluck('id');
        $out = [];
        foreach ($db::table('deliverable_versions as v')->join('deliverables as d', 'v.deliverable_id', '=', 'd.id')->whereIn('d.project_id', $ids)->whereNotNull('v.published_at')->where('v.review_status', 'pending')->get(['d.project_id', 'd.title', 'v.revision', 'v.id']) as $row) {
            $out[$row->project_id][] = ['title' => __(':title · version :revision', ['title' => $row->title, 'revision' => $row->revision]), 'url' => '?view=files&open='.$row->id];
        }
        foreach ($db::table('phase_gates as g')->whereIn('project_id', $ids)->where('shared', true)->where('approval', true)->whereNull('response')->whereNotExists(fn ($q) => $q->from('phase_gates as newer')->whereColumn('newer.phase_id', 'g.phase_id')->whereColumn('newer.revision', '>', 'g.revision'))->get(['project_id', 'name', 'id']) as $row) {
            $out[$row->project_id][] = ['title' => __(':title · exit gate', ['title' => $row->name]), 'url' => '#gate-'.$row->id];
        }
        foreach ($db::table('delivery_records')->whereIn('project_id', $ids)->where('shared', true)->where('kind', 'Change')->where('status', 'Awaiting client')->get(['project_id', 'title', 'id']) as $row) {
            $out[$row->project_id][] = ['title' => $row->title, 'url' => '#change-'.$row->id];
        }

        return $out;
    }
}
