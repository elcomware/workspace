<?php

namespace App\Contracts\Calendar;

use Illuminate\Container\Attributes\Bind;

#[Bind(UnconfiguredAccountingYears::class)]
interface AccountingYears
{
    /** @return list<AccountingYearWindow> Confirmed windows ordered by their start date. */
    public function timeline(int $organizationId, int $entityId): array;

    public function baseline(int $organizationId, int $entityId): ?AccountingYearWindow;

    /** Resolve only from an explicitly confirmed entity baseline; older unknown dates return null. */
    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow;
}
