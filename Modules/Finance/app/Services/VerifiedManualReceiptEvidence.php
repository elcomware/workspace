<?php

namespace Modules\Finance\Services;

/** Finance-local exact verified allocation witness, never a payment instruction. */
final readonly class VerifiedManualReceiptEvidence
{
    /** @param numeric-string $amount */
    public function __construct(
        public int $receiptId,
        public string $amount,
        public int $receivableAccountId,
        public string $verifiedAt,
        public string $digest,
    ) {}
}
