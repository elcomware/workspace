<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\SalesFigures;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** Sales' implementation of the core pipeline and agreed-value figures. */
final class SalesStageFigures implements SalesFigures
{
    public function stageCounts(int $organizationId): array
    {
        $counts = DB::table('opportunities')
            ->where('organization_id', $organizationId)
            ->selectRaw('stage_id, count(*) as total')
            ->groupBy('stage_id')
            ->pluck('total', 'stage_id');

        $stages = [];
        foreach (DB::table('pipeline_stages')->where('organization_id', $organizationId)->orderBy('position')->orderBy('id')->get(['id', 'name']) as $stage) {
            $name = (string) $stage->name;
            $stages[$name] = ($stages[$name] ?? 0) + (int) ($counts[$stage->id] ?? 0);
        }

        return $stages;
    }

    public function wonOpportunities(int $organizationId): Tally
    {
        $total = DB::table('opportunities')->where('organization_id', $organizationId)->count();
        $won = DB::table('opportunities')
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.stage_id')
            ->where('opportunities.organization_id', $organizationId)
            ->whereRaw('lower(pipeline_stages.name) = ?', ['won'])
            ->count();

        return new Tally($won, $total);
    }

    public function acceptedValueByAccount(int $organizationId): array
    {
        $rows = DB::table('proposal_lines')
            ->join('proposals', 'proposals.id', '=', 'proposal_lines.proposal_id')
            ->join('opportunities', 'opportunities.id', '=', 'proposals.opportunity_id')
            ->where('proposal_lines.organization_id', $organizationId)
            ->where('proposals.status', 'accepted')
            ->groupBy('opportunities.account_id')
            ->selectRaw('opportunities.account_id as account_id, sum(proposal_lines.quantity * proposal_lines.unit_price * (1 + proposal_lines.tax_rate / 100)) as total')
            ->get();

        $values = [];
        foreach ($rows as $row) {
            $values[(int) $row->account_id] = round((float) $row->total, 2);
        }

        return $values;
    }
}
