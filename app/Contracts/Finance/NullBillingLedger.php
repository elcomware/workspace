<?php

namespace App\Contracts\Finance;

final class NullBillingLedger implements BillingLedger
{
    public function movements(int $organizationId): array
    {
        return [];
    }
}
