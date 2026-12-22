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
        $postgres = DB::getDriverName() === 'pgsql';
        $source = $postgres ? "e.attribution->>'source_page'" : "json_extract(e.attribution, '$.source_page')";
        // Only ingestion-verified offer identities enter historical reporting. A
        // retired offer still belongs to its previously recorded enquiry source.
        $verifiedOffer = $postgres
            ? "($source ~ '^offers/[a-zA-Z0-9-]{1,48}$' AND jsonb_typeof(e.attribution->'source_offer_id') = 'number' AND e.attribution->>'source_offer_id' ~ '^[1-9][0-9]*$' AND e.attribution->>'source_language' IN ('en','fr'))"
            : "(substr($source,1,7) = 'offers/' AND length(substr($source,8)) BETWEEN 1 AND 48 AND substr($source,8) NOT GLOB '*[^a-zA-Z0-9-]*' AND json_type(e.attribution,'$.source_offer_id') = 'integer' AND json_extract(e.attribution,'$.source_offer_id') > 0 AND json_extract(e.attribution,'$.source_language') IN ('en','fr'))";
        $rows = DB::table('enquiries as e')
            ->leftJoin('opportunities as o', fn (JoinClause $j) => $j->on('o.enquiry_id', '=', 'e.id')->on('o.organization_id', '=', 'e.organization_id'))
            ->where('e.organization_id', $organizationId)
            ->where('e.attribution->page', 'contact')->whereIn('e.attribution->language', ['en', 'fr'])
            ->selectRaw('CASE WHEN '.$source.' IN ('.implode(',', array_fill(0, count($known), '?')).') THEN '.$source.' WHEN '.$verifiedOffer.' THEN '.$source.' ELSE NULL END AS source_page', $known)
            ->selectRaw('COUNT(DISTINCT e.id) AS enquiries, COUNT(DISTINCT o.id) AS opportunities')
            ->groupByRaw('1')->get()
            ->map(static fn (object $r): array => ['page' => $r->source_page === null ? null : (string) $r->source_page, 'enquiries' => (int) $r->enquiries, 'opportunities' => (int) $r->opportunities])->all();
        usort($rows, static fn ($a, $b) => ($a['page'] === null) <=> ($b['page'] === null) ?: $b['enquiries'] <=> $a['enquiries'] ?: strcmp($a['page'] ?? '', $b['page'] ?? ''));

        return $rows;
    }
}
