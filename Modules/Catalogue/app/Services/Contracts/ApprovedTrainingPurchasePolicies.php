<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Catalogue\PublicProductCategory;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Catalogue\TrainingPurchasePolicies;
use Modules\Catalogue\Models\Offer;

final readonly class ApprovedTrainingPurchasePolicies implements TrainingPurchasePolicies
{
    public function __construct(private PurchasableOffers $offers) {}

    public function options(int $organizationId, string $search, string $on): array
    {
        $options = $this->offers->options($organizationId, $search, $on);
        $training = Offer::query()->where('organization_id', $organizationId)->whereIn('id', array_map(fn (PurchaseSnapshot $row) => $row->offerId, $options))->where('published_content->product_category', PublicProductCategory::Training->value)->pluck('id')->all();

        return array_values(array_filter($options, fn (PurchaseSnapshot $row) => in_array($row->offerId, $training, true)));
    }

    public function lock(int $organizationId, string $code, string $currency, string $on): ?PurchaseSnapshot
    {
        $purchase = $this->offers->lock($organizationId, $code, $currency, $on);
        if ($purchase === null) {
            return null;
        }
        $offer = Offer::query()->where('organization_id', $organizationId)->whereKey($purchase->offerId)->lockForUpdate()->first();

        return ($offer?->published_content['product_category'] ?? null) === PublicProductCategory::Training->value ? $purchase : null;
    }
}
