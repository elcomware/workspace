<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;
use Modules\Catalogue\Support\PublicOfferCode;

final class ApprovedPurchasableOffers implements PurchasableOffers
{
    public function __construct(private readonly LegalEntities $entities) {}

    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PurchaseSnapshot
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $on)) {
            return null;
        }
        $offers = Offer::query()->where('organization_id', $organizationId)->whereRaw(PublicOfferCode::SQL.' = ?', [$publicCode])->limit(2)->get();
        if ($offers->count() !== 1) {
            return null;
        }
        $offer = $offers->firstOrFail();
        $hash = PurchasePolicyTerms::publicationHash($offer);
        if ($hash === null) {
            return null;
        }
        $policy = OfferPurchasePolicy::query()->where('organization_id', $organizationId)->where('offer_id', $offer->id)->where('status', 'approved')->latest('id')->first();
        if ($policy === null || $policy->mode !== PurchaseMode::FixedRequest || $policy->publication_hash !== $hash) {
            return null;
        }
        $t = $policy->terms;
        if ($t['currency'] !== $currency || $t['effective_from'] > $on || (isset($t['effective_to']) && $t['effective_to'] < $on)) {
            return null;
        }
        $entity = $this->entities->find($organizationId, (int) $t['seller_id']);
        if ($entity === null || $entity->status !== 'active' || $entity->currency !== $currency) {
            return null;
        }

        return new PurchaseSnapshot(
            id: $policy->id, organizationId: $organizationId, offerId: $offer->id, offerCode: $publicCode,
            titleEn: (string) $t['title_en'], titleFr: (string) $t['title_fr'],
            mode: $policy->mode, fulfilment: $policy->fulfilment, sellerId: $entity->id,
            currency: $currency, minorUnits: (int) $t['minor_units'], net: (string) $t['net'], taxRate: (string) $t['tax_rate'],
            tax: (string) $t['tax'], total: (string) $t['total'], taxPolicy: (string) $t['tax_policy'],
            termsVersion: (string) $t['terms_version'], termsEn: (string) $t['terms_en'], termsFr: (string) $t['terms_fr'],
            scopeEn: (string) $t['scope_en'], scopeFr: (string) $t['scope_fr'], publicationHash: $hash,
            effectiveFrom: (string) $t['effective_from'], effectiveTo: isset($t['effective_to']) ? (string) $t['effective_to'] : null,
        );
    }
}
