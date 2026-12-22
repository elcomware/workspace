<?php

namespace App\Contracts\Sales;

final class NullQuotedWork implements QuotedWork
{
    public function linesForYear(int $organizationId, int $year): array
    {
        return [];
    }

    public function summaryForPeriod(int $organizationId, string $from, string $through): ?array
    {
        return null;
    }
}
