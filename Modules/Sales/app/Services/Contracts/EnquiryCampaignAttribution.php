<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\CampaignResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Enquiry;

final class EnquiryCampaignAttribution implements CampaignAttribution
{
    public function isAvailable(): bool
    {
        return true;
    }

    public function byCampaign(int $organizationId): array
    {
        $rows = DB::table('enquiries')
            ->leftJoin('opportunities', function ($join): void {
                $join->on('opportunities.enquiry_id', '=', 'enquiries.id')
                    ->on('opportunities.organization_id', '=', 'enquiries.organization_id');
            })
            ->where('enquiries.organization_id', $organizationId)
            ->whereNotNull('enquiries.campaign_id')
            ->groupBy('enquiries.campaign_id')
            ->select('enquiries.campaign_id', DB::raw('COUNT(enquiries.id) as enquiries_count'), DB::raw('COUNT(opportunities.id) as converted_count'))
            ->get();

        $results = [];
        foreach ($rows as $row) {
            $id = (int) $row->campaign_id;
            $results[$id] = new CampaignResult($id, (int) $row->enquiries_count, (int) $row->converted_count);
        }

        return $results;
    }

    public function signedByCampaign(int $organizationId): array
    {
        $query = DB::table('contracts as c')
            ->join('proposals as p', fn ($j) => $j->on('c.proposal_id', '=', 'p.id')->on('c.organization_id', '=', 'p.organization_id'))
            ->join('opportunities as o', fn ($j) => $j->on('p.opportunity_id', '=', 'o.id')->on('p.organization_id', '=', 'o.organization_id'))
            ->join('enquiries as e', fn ($j) => $j->on('o.enquiry_id', '=', 'e.id')->on('o.organization_id', '=', 'e.organization_id'))
            ->leftJoin('proposal_lines as l', fn ($j) => $j->on('p.id', '=', 'l.proposal_id')->on('p.organization_id', '=', 'l.organization_id'))
            ->where('c.organization_id', $organizationId)
            ->whereNotNull('c.signed_at')->whereNotNull('e.campaign_id')
            ->groupBy('e.campaign_id', 'p.currency')->orderBy('e.campaign_id')->orderBy('p.currency')
            ->select('e.campaign_id', 'p.currency')->selectRaw('COUNT(DISTINCT c.id) AS contract_count');
        if (DB::connection()->getDriverName() === 'pgsql') {
            $query->selectRaw('CASE WHEN COUNT(DISTINCT CASE WHEN l.id IS NULL THEN c.id END) = 0 THEN CAST(SUM(l.quantity * l.unit_price) AS TEXT) ELSE NULL END AS signed_value');
        } else {
            $query->selectRaw('NULL AS signed_value');
        }

        $result = [];
        foreach ($query->get() as $row) {
            $result[(int) $row->campaign_id][] = [
                'currency' => (string) $row->currency,
                'contracts' => (int) $row->contract_count,
                'value' => is_string($row->signed_value) ? $row->signed_value : null,
            ];
        }

        return $result;
    }

    public function proposalEnquiriesByCampaign(int $organizationId): array
    {
        return DB::table('enquiries as e')
            ->join('opportunities as o', fn ($j) => $j->on('o.enquiry_id', '=', 'e.id')->on('o.organization_id', '=', 'e.organization_id'))
            ->where('e.organization_id', $organizationId)
            ->whereNotNull('e.campaign_id')
            ->whereExists(fn ($proposal) => $proposal->selectRaw('1')->from('proposals as p')->whereColumn('p.organization_id', 'o.organization_id')->whereColumn('p.opportunity_id', 'o.id'))
            ->groupBy('e.campaign_id')
            ->select('e.campaign_id')->selectRaw('COUNT(DISTINCT e.id) AS enquiry_count')
            ->pluck('enquiry_count', 'campaign_id')->mapWithKeys(fn ($count, $id) => [(int) $id => (int) $count])->all();
    }

    public function signedCampaignContracts(int $organizationId): Builder
    {
        return DB::table('contracts as c')
            ->join('proposals as p', fn ($j) => $j->on('p.organization_id', '=', 'c.organization_id')->on('p.id', '=', 'c.proposal_id'))
            ->join('opportunities as o', fn ($j) => $j->on('o.organization_id', '=', 'p.organization_id')
                ->on('o.id', '=', 'p.opportunity_id')->on('o.account_id', '=', 'c.account_id'))
            ->join('enquiries as e', fn ($j) => $j->on('e.organization_id', '=', 'o.organization_id')->on('e.id', '=', 'o.enquiry_id'))
            ->where('c.organization_id', $organizationId)->whereNotNull('c.signed_at')->where('c.signed_at', '<=', now())
            ->whereNotNull('e.campaign_id')
            ->select('c.organization_id', 'c.account_id', 'c.id as contract_id', 'e.campaign_id');
    }

    public function totalEnquiries(int $organizationId): int
    {
        return Enquiry::query()->where('organization_id', $organizationId)->count();
    }
}
