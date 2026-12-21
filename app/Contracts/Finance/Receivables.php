<?php

namespace App\Contracts\Finance;

use App\Contracts\Workspace\PrioritySource;
use App\Contracts\Workspace\Tally;
use Illuminate\Container\Attributes\Bind;

/**
 * Money owed to the organisation. `openInvoices()` counts invoices not yet
 * paid (or voided) of all invoices. As a priority source it lists unpaid
 * invoices by due date to members holding `finance.manage`.
 * Implemented by the Finance module.
 */
#[Bind(NullReceivables::class)]
interface Receivables extends PrioritySource
{
    public function openInvoices(int $organizationId): Tally;
}
