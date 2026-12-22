<?php

namespace Modules\Payroll\Services\Contracts;

use App\Contracts\Calendar\AccountingYearEvidence;
use App\Contracts\Calendar\AccountingYearWindow;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PayrollAccountingYearEvidence implements AccountingYearEvidence
{
    public function conflictsWithBaseline(int $organizationId, int $entityId, AccountingYearWindow $year): bool
    {
        foreach ($this->sources($organizationId, $entityId) as $query) {
            if ($query->where('starts_on', '<=', $year->end)->where('ends_on', '>=', $year->start)
                ->where(fn (Builder $range) => $range->where('fiscal_year_starts_on', '<>', $year->start)->orWhere('fiscal_year_ends_on', '<>', $year->end))->exists()) {
                return true;
            }
        }

        return false;
    }

    public function hasRecordsFrom(int $organizationId, int $entityId, string $firstDate): bool
    {
        foreach ($this->sources($organizationId, $entityId) as $query) {
            if ($query->where('ends_on', '>=', $firstDate)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Builder> */
    private function sources(int $organizationId, int $entityId): array
    {
        return array_map(
            static fn (string $table): Builder => DB::table($table)->where('organization_id', $organizationId)->where('legal_entity_id', $entityId),
            ['payroll_parameter_activations', 'payroll_employer_activations'],
        );
    }
}
