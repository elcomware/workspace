<?php

namespace App\Contracts\Calendar;

final class UnconfiguredAccountingYears implements AccountingYears
{
    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow
    {
        return null;
    }
}
