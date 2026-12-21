<?php

namespace App\Contracts\Sales;

final class NullQuotedWork implements QuotedWork
{
    public function linesForYear(int $organizationId, int $year): array
    {
        return [];
    }
}
