<?php

namespace Modules\Strategy\Services\Contracts;

use App\Contracts\Strategy\AnnualTarget;
use App\Contracts\Strategy\AnnualTargets;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Indicators of every unit's annual plan, with the latest measurement
 * when it falls within the plan year.
 */
final class IndicatorAnnualTargets implements AnnualTargets
{
    public function forOrganization(int $organizationId): array
    {
        return array_values($this->query($organizationId)->orderByDesc('a.year')->orderBy('u.name')->orderBy('o.title')->get()
            ->map(fn (object $row): AnnualTarget => $this->target($row))
            ->all());
    }

    public function find(int $organizationId, int $indicatorId): ?AnnualTarget
    {
        $row = $this->query($organizationId)->where('i.id', $indicatorId)->first();

        return $row === null ? null : $this->target($row);
    }

    public function annualPlanExists(int $organizationId, int $annualPlanId): bool
    {
        return DB::table('annual_plans')->where('organization_id', $organizationId)->where('id', $annualPlanId)->exists();
    }

    private function query(int $organizationId): Builder
    {
        $latest = fn (string $column): Builder => DB::table('measurements as m')
            ->whereColumn('m.indicator_id', 'i.id')
            ->orderByDesc('m.period_end')
            ->limit(1)
            ->select('m.'.$column);

        return DB::table('indicators as i')
            ->join('objectives as o', 'o.id', '=', 'i.objective_id')
            ->join('annual_plans as a', 'a.id', '=', 'o.annual_plan_id')
            ->join('strategic_plans as s', 's.id', '=', 'a.plan_id')
            ->join('units as u', 'u.id', '=', 'a.unit_id')
            ->where('i.organization_id', $organizationId)
            ->select(['i.id', 'a.year', 'u.name as unit_name', 'o.title as objective', 's.name as plan', 'i.name as measure', 'i.target', 'i.unit as symbol'])
            ->selectSub($latest('actual'), 'actual')
            ->selectSub($latest('period_end'), 'period_end');
    }

    private function target(object $row): AnnualTarget
    {
        /** @var object{id: int|string, year: int|string, unit_name: string, objective: string, plan: string, measure: string, target: string|float, symbol: string, actual: string|float|null, period_end: string|null} $row */
        $inYear = $row->period_end !== null && str_starts_with((string) $row->period_end, (string) $row->year);

        return new AnnualTarget(
            indicatorId: (int) $row->id,
            year: (int) $row->year,
            unit: $row->unit_name,
            objective: $row->objective,
            plan: $row->plan,
            measure: $row->measure,
            target: (float) $row->target,
            symbol: $row->symbol,
            actual: $inYear && $row->actual !== null ? (float) $row->actual : null,
        );
    }
}
