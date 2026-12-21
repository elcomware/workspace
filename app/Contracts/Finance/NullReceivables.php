<?php

namespace App\Contracts\Finance;

use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\Tally;

final class NullReceivables implements Receivables
{
    public function openInvoices(int $organizationId): Tally
    {
        return new Tally;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
