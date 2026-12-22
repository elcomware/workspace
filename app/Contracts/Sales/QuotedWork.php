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

    /**
     * Non-draft proposals with quoted lines created in the inclusive company reporting window.
     * Exact pre-tax quoted value is unavailable on engines without fixed-precision NUMERIC.
     *
     * @return list<array{currency:string,proposals:int,quotedValue:?string}>|null
     */
    public function summaryForPeriod(int $organizationId, string $from, string $through): ?array;
}
