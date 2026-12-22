<?php

namespace Modules\Payroll\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\FiscalYearBounds;

final class ReviewedPayrollCalendar
{
    public function __construct(private readonly AccountingYears $years) {}

    public function forDate(int $orgId, LegalEntitySummary $entity, string $date): ?AccountingYearWindow
    {
        $window = $this->years->resolve($orgId, $entity->id, $date);
        if ($window !== null || $this->years->baseline($orgId, $entity->id) !== null) {
            return $window;
        }

        $start = FiscalYearBounds::start($date, $entity->fiscalYearStartMonth);
        $end = $start->copy()->addYear()->subDay();
        if ($start->year < 1 || $end->year > 9999) {
            return null;
        }

        return new AccountingYearWindow($start->toDateString(), $end->toDateString(), $entity->fiscalYearStartMonth, false);
    }
}
