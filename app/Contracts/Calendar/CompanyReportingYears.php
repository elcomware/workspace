<?php

namespace App\Contracts\Calendar;

use Illuminate\Container\Attributes\Bind;

#[Bind(UnconfiguredCompanyReportingYears::class)]
interface CompanyReportingYears
{
    /** Resolve the explicitly configured company reporting year, separate from accounting and employment cycles. */
    public function resolve(int $organizationId, string $date): ?CompanyReportingWindow;
}
