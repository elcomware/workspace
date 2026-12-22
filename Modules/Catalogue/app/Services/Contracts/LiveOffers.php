<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use Illuminate\Support\Facades\DB;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Support\PublicOfferCode;

final class LiveOffers implements PublishedOffers
{
    public function entries(int $organizationId): array
    {
        $entries = [];
        // Count every tenant row, even draft and inactive rows, so a
        // legacy collision cannot rebind when either offer changes visibility.
        $unique = Offer::query()
            ->where('organization_id', $organizationId)
            ->selectRaw(PublicOfferCode::SQL)
            ->groupByRaw(PublicOfferCode::SQL)
            ->havingRaw('count(*) = 1');
        $offers = Offer::query()->where('organization_id', $organizationId)
            ->whereIn(DB::raw(PublicOfferCode::SQL), $unique)
            ->where('active', true)->whereNotNull('published_content')->orderBy('id')->get();

        foreach ($offers as $offer) {
            if (is_array($offer->published_content)) {
                $entries[] = new PublishedEntry(PublicOfferCode::forCode($offer->code), 'offer', $offer->updated_at->toIso8601String(), $offer->published_content, $offer->id);
            }
        }

        return $entries;
    }
}
