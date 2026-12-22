<?php

namespace App\Contracts\Calendar;

final readonly class AccountingYearWindow
{
    public function __construct(
        public string $start,
        public string $end,
        public int $startMonth,
        public bool $confirmed,
    ) {}
}
