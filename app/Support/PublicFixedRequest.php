<?php

namespace App\Support;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use Illuminate\Encryption\Encrypter;

/** The reviewed public request projection and its exact immutable server-side witness. */
final class PublicFixedRequest
{
    public static function eligible(PurchaseSnapshot $policy): bool
    {
        return $policy->mode === PurchaseMode::FixedRequest && $policy->fulfilment === FulfilmentKind::Service;
    }

    /** @return array<string, int|string|null> */
    public static function snapshot(PurchaseSnapshot $policy): array
    {
        return [
            'policy_id' => $policy->id, 'organization_id' => $policy->organizationId,
            'offer_id' => $policy->offerId, 'offer_code' => $policy->offerCode,
            'mode' => $policy->mode->value, 'fulfilment' => $policy->fulfilment->value,
            'seller_id' => $policy->sellerId, 'currency' => $policy->currency, 'minor_units' => $policy->minorUnits,
            'net' => $policy->net, 'tax_rate' => $policy->taxRate, 'tax' => $policy->tax, 'total' => $policy->total,
            'tax_policy' => $policy->taxPolicy, 'title_en' => $policy->titleEn, 'title_fr' => $policy->titleFr,
            'terms_version' => $policy->termsVersion, 'terms_en' => $policy->termsEn, 'terms_fr' => $policy->termsFr,
            'scope_en' => $policy->scopeEn, 'scope_fr' => $policy->scopeFr,
            'publication_hash' => $policy->publicationHash, 'effective_from' => $policy->effectiveFrom,
            'effective_to' => $policy->effectiveTo,
        ];
    }

    public static function version(PurchaseSnapshot $policy, Encrypter $encryption): string
    {
        return hash_hmac('sha256', json_encode(self::snapshot($policy), JSON_THROW_ON_ERROR), $encryption->getKey());
    }

    /**
     * Only reviewed, public commercial wording; never internal identifiers.
     *
     * @return array<string, int|string|null>
     */
    public static function present(PurchaseSnapshot $policy, string $lang, Encrypter $encryption): array
    {
        return [
            'title' => $lang === 'fr' ? $policy->titleFr : $policy->titleEn,
            'scope' => $lang === 'fr' ? $policy->scopeFr : $policy->scopeEn,
            'terms' => $lang === 'fr' ? $policy->termsFr : $policy->termsEn,
            'terms_version' => $policy->termsVersion,
            'currency' => $policy->currency, 'minor_units' => $policy->minorUnits,
            'net' => $policy->net, 'tax' => $policy->tax, 'total' => $policy->total,
            'effective_to' => $policy->effectiveTo,
            'version' => self::version($policy, $encryption),
        ];
    }
}
