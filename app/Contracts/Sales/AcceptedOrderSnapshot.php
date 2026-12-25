<?php

namespace App\Contracts\Sales;

/** Immutable accepted commercial terms; no payment or delivery claim. */
final readonly class AcceptedOrderSnapshot
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public string $reference,
        public int $accountId,
        public int $sellerId,
        public int $purchasePolicyId,
        public int $offerId,
        public string $offerCode,
        public string $publicationHash,
        public string $fulfilment,
        public string $currency,
        public int $minorUnits,
        public string $net,
        public string $taxRate,
        public string $tax,
        public string $total,
        public string $taxPolicy,
        public string $titleEn,
        public string $titleFr,
        public string $scopeEn,
        public string $scopeFr,
        public string $termsVersion,
        public string $termsEn,
        public string $termsFr,
        public string $acceptedAt,
        public string $buyerAcceptedOn,
        /** fixed_request (staff-recorded) or digital (verified buyer intent). */
        public string $origin = 'fixed_request',
    ) {}
}
