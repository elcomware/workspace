<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingPaymentEvidence::class)]
interface TrainingPaymentEvidence
{
    /** Requires a caller-owned transaction and authoritative exact full payment. */
    public function lock(int $organizationId, int $orderId): ?VerifiedTrainingPayment;
}
