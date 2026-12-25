<?php

namespace Modules\Sales\Services;

use App\Contracts\Catalogue\PurchaseSnapshot;

/** Common exact historical commercial line used by staff and verified-buyer orders. */
final class OrderLineFields
{
    /** @return array<string,mixed> */
    public static function from(PurchaseSnapshot $snapshot): array
    {
        return [
            'origin' => $snapshot->mode->value,
            'offer_id' => $snapshot->offerId, 'purchase_policy_id' => $snapshot->id,
            'offer_code' => $snapshot->offerCode, 'publication_hash' => $snapshot->publicationHash,
            'fulfilment' => $snapshot->fulfilment->value, 'title_en' => $snapshot->titleEn, 'title_fr' => $snapshot->titleFr,
            'scope_en' => $snapshot->scopeEn, 'scope_fr' => $snapshot->scopeFr, 'terms_version' => $snapshot->termsVersion,
            'terms_en' => $snapshot->termsEn, 'terms_fr' => $snapshot->termsFr, 'effective_from' => $snapshot->effectiveFrom, 'effective_to' => $snapshot->effectiveTo,
            'tax_policy' => $snapshot->taxPolicy, 'net' => $snapshot->net, 'tax_rate' => $snapshot->taxRate, 'tax' => $snapshot->tax, 'total' => $snapshot->total,
        ];
    }
}
