<?php

namespace App\Contracts\Calendar;

use Illuminate\Container\Attributes\Bind;

#[Bind(UnconfiguredAccountingYears::class)]
interface AccountingYears
{
    /** Resolve only from an explicitly confirmed entity baseline; older unknown dates return null. */
    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow;
}
