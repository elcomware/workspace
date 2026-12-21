<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

/**
 * Issued invoices and received payments as dated movements, for billing
 * charts and project reports. Drafts are excluded.
 * Implemented by the Finance module.
 */
#[Bind(NullBillingLedger::class)]
interface BillingLedger
{
    /** @return list<BillingMovement> sorted by date */
    public function movements(int $organizationId): array;
}
