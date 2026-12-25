<?php

namespace Modules\Catalogue\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Catalogue\PurchaseSnapshot;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Support\PublicOfferCode;

final class PurchaseSnapshotFactory
{
    public static function make(int $organizationId, Offer $offer, OfferPurchasePolicy $policy, LegalEntitySummary $entity, string $hash): PurchaseSnapshot
    {
        $t = $policy->terms;
        $publicCode = PublicOfferCode::forCode($offer->code);
        $currency = $entity->currency;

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
