<?php

namespace App\Support\Numbering;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class FiscalReferenceEvidence
{
    /** @param list<string> $starts Dates whose existing FY counters will be kept. */
    public function hasCounter(int $organizationId, int $entityId, array $starts): bool
    {
        $keys = array_unique(array_map(static fn (string $date): string => 'FY'.substr($date, 0, 4), $starts));

        return DB::table('numbering_schemes as scheme')
            ->join('numbering_counters as counter', static function (JoinClause $join): void {
                $join->on('counter.organization_id', '=', 'scheme.organization_id')->on('counter.scheme_id', '=', 'scheme.id');
            })->where('scheme.organization_id', $organizationId)
            ->where(static fn (Builder $query) => $query->where('scheme.legal_entity_id', $entityId)->orWhereNull('scheme.legal_entity_id'))
            ->where('scheme.reset', 'fiscal_year')->whereIn('counter.period_key', $keys)
            ->whereColumn('counter.last_value', '>=', 'scheme.start_at')->exists();
    }
}
