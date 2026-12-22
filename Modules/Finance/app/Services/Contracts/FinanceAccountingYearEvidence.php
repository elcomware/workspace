<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Calendar\AccountingYearEvidence;
use App\Contracts\Calendar\AccountingYearWindow;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FinanceAccountingYearEvidence implements AccountingYearEvidence
{
    public function conflictsWithBaseline(int $organizationId, int $entityId, AccountingYearWindow $year): bool
    {
        return $this->scope('fiscal_periods', $organizationId, $entityId)->where('starts', '<=', $year->end)->where('ends', '>=', $year->start)
            ->where(fn (Builder $query) => $query->where('starts', '<', $year->start)->orWhere('ends', '>', $year->end))->exists()
            || $this->scope('reviewed_invoice_tax_activations', $organizationId, $entityId)->where('starts_on', '<=', $year->end)->where('ends_on', '>=', $year->start)
                ->where(fn (Builder $query) => $query->where('fiscal_year_starts_on', '<>', $year->start)->orWhere('fiscal_year_ends_on', '<>', $year->end))->exists();
    }

    public function hasRecordsFrom(int $organizationId, int $entityId, string $firstDate): bool
    {
        return $this->scope('fiscal_periods', $organizationId, $entityId)->where('ends', '>=', $firstDate)->exists()
            || $this->scope('invoices', $organizationId, $entityId)->where('issued_on', '>=', $firstDate)->exists()
            || $this->scope('reviewed_invoice_tax_activations', $organizationId, $entityId)->where('ends_on', '>=', $firstDate)->exists();
    }

    private function scope(string $table, int $organizationId, int $entityId): Builder
    {
        return DB::table($table)->where('organization_id', $organizationId)->where('legal_entity_id', $entityId);
    }
}
