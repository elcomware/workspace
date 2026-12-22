<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\CampaignResult;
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

    public function totalEnquiries(int $organizationId): int
    {
        return Enquiry::query()->where('organization_id', $organizationId)->count();
    }
}
