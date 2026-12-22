<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\PageEnquiryAttribution;
use App\Support\PublicSiteRoutes;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class WebsitePageEnquiryAttribution implements PageEnquiryAttribution
{
    public function contactSources(int $organizationId): array
    {
        $known = PublicSiteRoutes::knownBriefSources();
        $source = DB::getDriverName() === 'pgsql' ? "e.attribution->>'source_page'" : "json_extract(e.attribution, '$.source_page')";
        $rows = DB::table('enquiries as e')
            ->leftJoin('opportunities as o', fn (JoinClause $j) => $j->on('o.enquiry_id', '=', 'e.id')->on('o.organization_id', '=', 'e.organization_id'))
            ->where('e.organization_id', $organizationId)
            ->where('e.attribution->page', 'contact')->whereIn('e.attribution->language', ['en', 'fr'])
            ->selectRaw('CASE WHEN '.$source.' IN ('.implode(',', array_fill(0, count($known), '?')).') THEN '.$source.' ELSE NULL END AS source_page', $known)
            ->selectRaw('COUNT(DISTINCT e.id) AS enquiries, COUNT(DISTINCT o.id) AS opportunities')
            ->groupByRaw('1')->get()
            ->map(static fn (object $r): array => ['page' => $r->source_page === null ? null : (string) $r->source_page, 'enquiries' => (int) $r->enquiries, 'opportunities' => (int) $r->opportunities])->all();
        usort($rows, static fn ($a, $b) => ($a['page'] === null) <=> ($b['page'] === null) ?: $b['enquiries'] <=> $a['enquiries'] ?: strcmp($a['page'] ?? '', $b['page'] ?? ''));

        return $rows;
    }
}
