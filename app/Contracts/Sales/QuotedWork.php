<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * Proposal lines that left draft, for portfolio analysis by offer and year.
 * Implemented by the Sales module.
 */
#[Bind(NullQuotedWork::class)]
interface QuotedWork
{
    /** @return list<QuotedLine> */
    public function linesForYear(int $organizationId, int $year): array;
}
