<?php

namespace App\Contracts\Catalogue;

/** A reviewed commercial policy, distinct from indicative website pricing. */
final readonly class PurchaseSnapshot
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $offerId,
        public string $offerCode,
        public string $titleEn,
        public string $titleFr,
        public PurchaseMode $mode,
        public FulfilmentKind $fulfilment,
        public int $sellerId,
        public string $currency,
        public int $minorUnits,
        public string $net,
        public string $taxRate,
        public string $tax,
        public string $total,
        public string $taxPolicy,
        public string $termsVersion,
        public string $termsEn,
        public string $termsFr,
        public string $scopeEn,
        public string $scopeFr,
        public string $publicationHash,
        public string $effectiveFrom,
        public ?string $effectiveTo,
    ) {}
}
