<?php

namespace App\Contracts\Calendar;

final readonly class CompanyReportingWindow
{
    public function __construct(public string $start, public string $end) {}
}
