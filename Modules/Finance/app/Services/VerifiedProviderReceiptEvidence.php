<?php

namespace Modules\Finance\Services;

/** Internal projection of an exact current posted provider source. */
final readonly class VerifiedProviderReceiptEvidence
{
    /** @param numeric-string $amount */
    public function __construct(public int $paymentId, public string $amount, public int $receivableAccountId, public string $verifiedAt, public string $digest) {}
}
