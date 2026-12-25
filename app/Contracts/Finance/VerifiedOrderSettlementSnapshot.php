<?php

namespace App\Contracts\Finance;

/** Independently verified exact full settlement, not invoice status or buyer/provider return. */
final readonly class VerifiedOrderSettlementSnapshot
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $accountId,
        public int $sellerId,
        public int $invoiceId,
        public string $currency,
        public int $minorUnits,
        public string $total,
        public string $verifiedAmount,
        public string $evidenceDigest,
        public int $revision,
        /** Original durable full-settlement event time in UTC, never retry time. */
        public string $verifiedFullAt,
    ) {}
}
