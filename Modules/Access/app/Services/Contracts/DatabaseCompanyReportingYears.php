<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Calendar\CompanyReportingWindow;
use App\Contracts\Calendar\CompanyReportingYears;
use Modules\Access\Services\OrganizationReportingCalendar;

final class DatabaseCompanyReportingYears implements CompanyReportingYears
{
    public function __construct(private readonly OrganizationReportingCalendar $calendar) {}

    public function resolve(int $organizationId, string $date): ?CompanyReportingWindow
    {
        $window = $this->calendar->resolve($organizationId, $date);

        return $window === null ? null : new CompanyReportingWindow($window['start'], $window['end']);
    }
}
