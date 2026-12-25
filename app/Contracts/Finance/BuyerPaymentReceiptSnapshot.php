<?php

namespace App\Contracts\Finance;

/** Buyer-facing confirmed payment metadata, not a tax invoice or a provider token. */
final readonly class BuyerPaymentReceiptSnapshot
{
    public function __construct(
        public string $reference,
        public string $orderReference,
        public string $invoiceReference,
        public string $paidOn,
        public string $seller,
        public ?string $sellerAddress,
        public string $orderedBy,
        public string $titleEn,
        public string $titleFr,
        public string $currency,
        public int $minorUnits,
        public string $amount,
    ) {}
}
