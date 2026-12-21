<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Catalogue\OfferPortfolio;
use App\Contracts\Catalogue\OfferSummary;
use Modules\Catalogue\Models\Offer;

final class CatalogueOfferPortfolio implements OfferPortfolio
{
    public function activeOffers(int $organizationId): array
    {
        return array_values(Offer::query()
            ->join('service_groups', 'service_groups.id', '=', 'offers.group_id')
            ->where('offers.organization_id', $organizationId)
            ->where('offers.active', true)
            ->orderBy('service_groups.name')
            ->orderBy('offers.name')
            ->get(['offers.id', 'offers.name', 'service_groups.name as group_name', 'service_groups.strategy as group_strategy'])
            ->map(static fn (Offer $offer): OfferSummary => new OfferSummary(
                $offer->id,
                $offer->name,
                (string) $offer->getAttribute('group_name'),
                is_string($offer->getAttribute('group_strategy')) ? $offer->getAttribute('group_strategy') : null,
            ))
            ->all());
    }
}
