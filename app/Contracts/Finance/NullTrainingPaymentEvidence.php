<?php

namespace App\Contracts\Finance;

final class NullTrainingPaymentEvidence implements TrainingPaymentEvidence
{
    public function lock(int $organizationId, int $orderId): ?VerifiedTrainingPayment
    {
        return null;
    }
}
