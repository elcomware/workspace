<?php

namespace App\Contracts\Calendar;

final class UnconfiguredAccountingYears implements AccountingYears
{
    public function timeline(int $organizationId, int $entityId): array
    {
        return [];
    }

    public function baseline(int $organizationId, int $entityId): ?AccountingYearWindow
    {
        return null;
    }

    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow
    {
        return null;
    }
}
