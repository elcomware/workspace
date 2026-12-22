<?php

namespace App\Contracts\Calendar;

final class UnconfiguredCompanyReportingYears implements CompanyReportingYears
{
    public function resolve(int $organizationId, string $date): ?CompanyReportingWindow
    {
        return null;
    }
}
