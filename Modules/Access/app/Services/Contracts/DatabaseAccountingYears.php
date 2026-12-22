<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\FiscalYearBounds;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatabaseAccountingYears implements AccountingYears
{
    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow
    {
        $row = $this->windows($organizationId, $entityId)->where('starts_on', '<=', $date)->orderByDesc('starts_on')->first();
        if ($row === null) {
            return null;
        }
        if ($date <= $row->ends_on) {
            return self::record($row);
        }

        // Only project after the last confirmed year, not into a gap within confirmed history.
        if ($this->windows($organizationId, $entityId)->where('starts_on', '>', $date)->exists()) {
            return null;
        }

        return self::project($date, (int) $row->start_month);
    }

    public function timeline(int $organizationId, int $entityId): array
    {
        return array_values($this->windows($organizationId, $entityId)->orderBy('starts_on')->get()->map(self::record(...))->all());
    }

    public function baseline(int $organizationId, int $entityId): ?AccountingYearWindow
    {
        $row = $this->windows($organizationId, $entityId)->orderBy('starts_on')->first();

        return $row === null ? null : self::record($row);
    }

    public function windows(int $organizationId, int $entityId): Builder
    {
        return DB::table('entity_accounting_year_windows')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId);
    }

    public static function project(string $date, int $startMonth): AccountingYearWindow
    {
        $start = FiscalYearBounds::start($date, $startMonth);

        return new AccountingYearWindow($start->toDateString(), $start->copy()->addYear()->subDay()->toDateString(), $startMonth, false);
    }

    private static function record(stdClass $row): AccountingYearWindow
    {
        return new AccountingYearWindow((string) $row->starts_on, (string) $row->ends_on, (int) $row->start_month, true);
    }
}
