<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use Modules\Catalogue\Models\Offer;

final class LiveOffers implements PublishedOffers
{
    public function entries(int $organizationId): array
    {
        $entries = [];
        foreach (Offer::query()->where('organization_id', $organizationId)->where('active', true)->whereNotNull('published_content')->orderBy('id')->get() as $offer) {
            if (is_array($offer->published_content)) {
                $entries[] = new PublishedEntry(str_replace('_', '-', $offer->code), 'offer', $offer->updated_at->toIso8601String(), $offer->published_content);
            }
        }

        return $entries;
    }
}
