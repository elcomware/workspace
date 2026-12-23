<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Shared annual/company numeric interpretation. Callers must authorize and
 * match each metric to its frozen definition before supplying it.
 *
 * @phpstan-import-type Observation from AuthoritativeIndicatorReadings
 *
 * @phpstan-type Window array{id:string,start:string,end:string,source:string,reducer:string,actual:string|null,numerator:string|null,denominator:string|null,expected:int,received:int,scalar_sum:string|null,scalar_count:int}
 * @phpstan-type Result array{actual:string|null,observations:list<Observation>,windows:list<Window>}
 */
final class B4wEvidenceReadings
{
    public function __construct(private readonly AuthoritativeIndicatorReadings $readings) {}

    /**
     * @param  array<int,string>  $compatible  Indicator ID to frozen reduction method.
     * @return array<int,Result>
     */
    public function read(int $organizationId, array $compatible, string $start, string $end, string $asOf, bool $trace): array
    {
        // A legacy source that crosses the report boundary or no longer
        // matches the metric is unknown, never replaced with manual values.
        $blocked = DB::table('indicator_source_periods as p')
            ->join('indicators as i', fn ($join) => $join->on('p.organization_id', 'i.organization_id')->on('p.indicator_id', 'i.id'))
            ->where('p.organization_id', $organizationId)->whereIntegerInRaw('p.indicator_id', array_keys($compatible))
            ->where('p.period_start', '<=', $end)->where('p.period_end', '>=', $start)
            ->where(fn ($query) => $query->where('p.period_start', '<', $start)->orWhere('p.period_end', '>', $end)
                ->orWhereColumn('p.unit', '<>', 'i.unit')->orWhereColumn('p.direction', '<>', 'i.direction'))
            ->distinct()->pluck('p.indicator_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $readable = array_diff_key($compatible, array_fill_keys($blocked, true));
        $series = $this->readings->series($organizationId, array_keys($readable), $start, $end, $trace, $asOf);
        $results = [];
        foreach ($compatible as $id => $method) {
            $resolved = isset($readable[$id]) ? IndicatorPeriodResult::resolved($series[$id], $method, $start, $end, $asOf) : ['actual' => null, 'selected' => []];
            $observations = $windows = [];
            if ($trace) {
                foreach ($resolved['selected'] as $index) {
                    $row = $series[$id][$index];
                    $evidence = $row['observations'] ?? [];
                    if ($evidence === []) {
                        throw new LogicException('Resolved annual evidence must identify its source observations.');
                    }
                    array_push($observations, ...$evidence);
                    $windows[] = ['id' => $row['id'], 'start' => $row['start'], 'end' => $row['end'], 'source' => $row['source'], 'reducer' => $row['reducer'],
                        'actual' => $row['actual'], 'numerator' => $row['numerator'], 'denominator' => $row['denominator'], 'expected' => $row['expected'],
                        'received' => $row['received'], 'scalar_sum' => $row['scalar_sum'], 'scalar_count' => $row['scalar_count']];
                }
            }
            $results[$id] = ['actual' => $resolved['actual'], 'observations' => $observations, 'windows' => $windows];
        }

        return $results;
    }
}
