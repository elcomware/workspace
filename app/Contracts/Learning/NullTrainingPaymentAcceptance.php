<?php

namespace App\Contracts\Learning;

final class NullTrainingPaymentAcceptance implements TrainingPaymentAcceptance
{
    public function settle(int $organizationId, int $orderId): ?string
    {
        return null;
    }
}
