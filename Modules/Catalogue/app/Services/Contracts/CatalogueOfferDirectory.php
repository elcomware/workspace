<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Catalogue\CatalogueOffer;
use App\Contracts\Catalogue\OfferCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPrice;

final class CatalogueOfferDirectory implements OfferCatalogue
{
    public function activeOffers(int $organizationId): array
    {
        return array_values($this->query($organizationId)->where('active', true)->orderBy('name')->get()
            ->map(fn (Offer $o): CatalogueOffer => $this->summary($o))
            ->all());
    }

    public function find(int $organizationId, int $offerId): ?CatalogueOffer
    {
        $offer = $this->query($organizationId)->whereKey($offerId)->first();

        return $offer instanceof Offer ? $this->summary($offer) : null;
    }

    public function currentPrice(int $organizationId, int $offerId, string $currency): ?string
    {
        $today = now()->toDateString();
        $price = OfferPrice::query()
            ->where('organization_id', $organizationId)
            ->where('offer_id', $offerId)
            ->where('currency', $currency)
            ->where('effective_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->orderByDesc('effective_from')
            ->first();

        return $price instanceof OfferPrice ? (string) $price->amount : null;
    }

    /** @return Builder<Offer> */
    private function query(int $organizationId): Builder
    {
        $today = now()->toDateString();

        return Offer::query()
            ->where('organization_id', $organizationId)
            ->with(['prices' => function ($query) use ($today): void {
                $query->where('effective_from', '<=', $today)
                    ->where(function ($inner) use ($today): void {
                        $inner->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
                    })
                    ->orderByDesc('effective_from');
            }]);
    }

    private function summary(Offer $o): CatalogueOffer
    {
        $price = $o->prices->first();

        return new CatalogueOffer(
            $o->id,
            $o->code,
            $o->name,
            $price instanceof OfferPrice ? (string) $price->amount : '0.0000',
            $price instanceof OfferPrice ? $price->currency : null,
        );
    }
}
