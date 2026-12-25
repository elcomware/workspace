<?php

namespace App\Contracts\Learning;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingPaymentAcceptance::class)]
interface TrainingPaymentAcceptance
{
    /** Revalidate authoritative Finance evidence; never accept an asserted payment. */
    public function settle(int $organizationId, int $orderId): ?string;
}
