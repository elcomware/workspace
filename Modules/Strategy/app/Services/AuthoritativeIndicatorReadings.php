<?php

namespace Modules\Strategy\Services;

use App\Models\Organization;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\ContributionCheckin;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\Measurement;

/**
 * Internal read model. Callers must authorise the indicator before exposing its aggregate.
 * No private narratives, appraisal data or source-side writes.
 *
 * @phpstan-type Observation array{kind:string,id:int,source_id:int,revision:int|null,observed_on:string,value:string|null,numerator:string|null,denominator:string|null}
 * @phpstan-type Reading array{source:string,reducer:string,unit:string,direction:string,actual:string|null,numerator:string|null,denominator:string|null,expected:int,received:int,pending:int,returned:int,overdue:bool}
 */
final class AuthoritativeIndicatorReadings
{
    /** @return Reading */
    public function period(Organization $organization, int $indicatorId, string $start, string $end): array
    {
        Validator::make(['start' => $start, 'end' => $end], ['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start']])->validate();
        $indicator = Indicator::query()->where('organization_id', $organization->id)->whereKey($indicatorId)->firstOrFail();
        /** @var IndicatorSourcePeriod|null $policy */
        $policy = IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)
            ->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->first();
        if ($policy !== null && ($policy->period_start->toDateString() !== $start || $policy->period_end->toDateString() !== $end)) {
            throw ValidationException::withMessages(['source' => __('Read the configured reporting window without overlap.')]);
        }
        $source = $policy !== null ? $policy->source : 'manual';
        $reducer = $policy !== null ? $policy->reducer : match ($indicator->method) {
            'Average' => 'average',
            'Total' => 'sum',
            default => 'latest',
        };
        $series = $this->series($organization->id, [$indicatorId], $start, $end)[$indicatorId];
        $result = ['source' => $source, 'reducer' => $reducer, 'unit' => $policy !== null ? $policy->unit : $indicator->unit, 'direction' => $policy !== null ? $policy->direction : $indicator->direction,
            'actual' => null, 'numerator' => null, 'denominator' => null, 'expected' => 1, 'received' => 0, 'pending' => 0, 'returned' => 0, 'overdue' => false];
        if ($policy !== null && isset($series[0])) {
            $row = $series[0];
            foreach (['actual', 'numerator', 'denominator', 'expected', 'received', 'pending', 'returned', 'overdue'] as $key) {
                $result[$key] = $row[$key];
            }
        } elseif ($series !== []) {
            $values = array_values(array_filter(array_column($series, 'actual'), static fn (?string $value): bool => $value !== null));
            if ($values !== []) {
                $result['actual'] = $this->reduce($reducer, $values);
                $result['received'] = 1;
            }
        }
        $result['overdue'] = $result['actual'] === null && $end < now()->toDateString();

        return $result;
    }

    /**
     * One chronological series per authorized indicator. Configured windows are
     * exclusive of manual records, including imported legacy conflicts.
     * Query count is independent of indicators, windows and allocation count.
     *
     * @param  list<int>  $indicatorIds
     * @return array<int,list<array{id:string,start:string,end:string,source:string,reducer:string,actual:string|null,numerator:string|null,denominator:string|null,scalar_sum:string|null,scalar_count:int,expected:int,received:int,pending:int,returned:int,overdue:bool,recorded_by:int|null,note:string,observations?:list<Observation>}>>
     */
    public function series(int $organizationId, array $indicatorIds, ?string $start = null, ?string $end = null, bool $withProvenance = false, ?string $asOf = null): array
    {
        if ($indicatorIds === []) {
            return [];
        }
        $today = $asOf ?? now()->toDateString();
        $policies = IndicatorSourcePeriod::query()->where('organization_id', $organizationId)->whereIntegerInRaw('indicator_id', $indicatorIds)
            ->when($start !== null, fn ($q) => $q->whereDate('period_end', '>=', $start))
            ->when($end !== null, fn ($q) => $q->whereDate('period_start', '<=', $end))
            ->orderBy('period_start')->orderBy('id')->get();
        foreach ($policies as $policy) {
            if (($start !== null && $policy->period_start->toDateString() < $start) || ($end !== null && $policy->period_end->toDateString() > $end)) {
                throw ValidationException::withMessages(['source' => __('Read the configured reporting window without overlap.')]);
            }
        }
        $policyIds = array_values($policies->map(static fn (IndicatorSourcePeriod $policy): int => $policy->id)->all());
        $allocations = DB::table('indicator_source_allocations')->where('organization_id', $organizationId)->whereIntegerInRaw('source_period_id', $policyIds)
            ->selectRaw('source_period_id, count(*) as allocated')->groupBy('source_period_id')->pluck('allocated', 'source_period_id');
        $latest = $this->bulkEntries($organizationId, $policyIds, false);
        $validated = $this->bulkEntries($organizationId, $policyIds, true);
        $krRows = DB::table('key_result_checkins as c')
            ->join('indicator_source_periods as p', function ($j): void {
                $j->on('p.organization_id', '=', 'c.organization_id')->on('p.key_result_id', '=', 'c.key_result_id')
                    ->on('c.observed_on', '>=', 'p.period_start')->on('c.observed_on', '<=', 'p.period_end');
            })->join('key_results as k', function ($j): void {
                $j->on('k.organization_id', '=', 'c.organization_id')->on('k.id', '=', 'c.key_result_id')->on('k.unit', '=', 'p.unit')->on('k.direction', '=', 'p.direction');
            })->join('indicators as i', function ($j): void {
                $j->on('i.organization_id', '=', 'p.organization_id')->on('i.id', '=', 'p.indicator_id')->on('i.objective_id', '=', 'k.objective_id');
            })->where('c.organization_id', $organizationId)->whereIntegerInRaw('p.id', $policyIds)->where('p.source', 'key_result')
            ->whereDate('c.observed_on', '<=', $today)
            ->selectRaw('p.id as policy_id, c.id, c.key_result_id, c.observed_on, c.value, row_number() over (partition by p.id order by c.observed_on desc, c.id desc) as position');
        $kr = DB::query()->fromSub($krRows, 'latest_kr')->where('position', 1)->get(['policy_id', 'id', 'key_result_id', 'observed_on', 'value'])->keyBy('policy_id');
        $manualColumns = $withProvenance ? ['id', 'indicator_id', 'period_end', 'actual'] : ['id', 'indicator_id', 'period_end', 'actual', 'recorded_by', 'note'];
        $manual = Measurement::query()->where('organization_id', $organizationId)->whereIntegerInRaw('indicator_id', $indicatorIds)
            ->when($start !== null, fn ($q) => $q->whereDate('period_end', '>=', $start))
            ->when($end !== null, fn ($q) => $q->whereDate('period_end', '<=', $end))
            ->whereDate('period_end', '<=', $today)->orderBy('period_end')->orderBy('id')->get($manualColumns)->groupBy('indicator_id');
        $series = [];
        $windows = $policies->groupBy('indicator_id');
        foreach ($indicatorIds as $indicatorId) {
            $rows = [];
            $remaining = ($manual->get($indicatorId) ?? collect())->values()->all();
            $position = 0;
            foreach ($windows->get($indicatorId) ?? collect() as $policy) {
                $first = $policy->period_start->toDateString();
                $last = $policy->period_end->toDateString();
                while (isset($remaining[$position]) && $remaining[$position]->period_end->toDateString() < $first) {
                    $rows[] = $this->manualRow($remaining[$position++], $withProvenance);
                }
                $window = [];
                while (isset($remaining[$position]) && $remaining[$position]->period_end->toDateString() <= $last) {
                    $window[] = $remaining[$position++];
                }
                $row = ['id' => 'source-'.$policy->id, 'start' => $first, 'end' => $last, 'source' => $policy->source, 'reducer' => $policy->reducer, 'actual' => null, 'numerator' => null, 'denominator' => null, 'scalar_sum' => null, 'scalar_count' => 0, 'expected' => 1, 'received' => 0, 'pending' => 0, 'returned' => 0, 'overdue' => false, 'recorded_by' => null, 'note' => ''];
                if ($withProvenance) {
                    $row['observations'] = [];
                }
                if ($policy->source === 'manual' && $window !== []) {
                    $values = array_map(static fn (Measurement $m): string => $m->actual, $window);
                    $row['actual'] = $this->reduce($policy->reducer, $values);
                    $row['scalar_sum'] = $this->reduce('sum', $values);
                    $row['scalar_count'] = count($values);
                    $row['received'] = 1;
                    if ($withProvenance) {
                        $observed = $policy->reducer === 'latest' ? array_slice($window, -1) : $window;
                        $row['observations'] = array_map(self::manualObservation(...), $observed);
                    }
                } elseif ($policy->source === 'key_result' && ($checkin = $kr->get($policy->id)) !== null) {
                    $row['actual'] = (string) BigDecimal::of((string) $checkin->value)->toScale(6);
                    $row['scalar_sum'] = $row['actual'];
                    $row['scalar_count'] = 1;
                    $row['received'] = 1;
                    if ($withProvenance) {
                        $row['observations'] = [self::observation('key_result_checkin', (int) $checkin->id, null, substr((string) $checkin->observed_on, 0, 10), $row['actual'], sourceId: (int) $checkin->key_result_id)];
                    }
                } elseif ($policy->source === 'contribution') {
                    $row['expected'] = (int) $allocations->get($policy->id, 0);
                    $current = $latest->get($policy->id) ?? collect();
                    $accepted = $validated->get($policy->id) ?? collect();
                    $row['pending'] = $current->where('status', 'submitted')->count();
                    $row['returned'] = $current->where('status', 'returned')->count();
                    $row['received'] = $accepted->count();
                    if ($row['expected'] > 0 && $row['received'] === $row['expected']) {
                        if ($policy->reducer === 'ratio') {
                            $n = BigDecimal::zero();
                            $d = BigDecimal::zero();
                            foreach ($accepted as $entry) {
                                if ($entry->numerator === null || $entry->denominator === null || ! BigDecimal::of($entry->denominator)->isPositive()) {
                                    $row['received']--;

                                    continue;
                                }
                                $n = $n->plus($entry->numerator);
                                $d = $d->plus($entry->denominator);
                            }
                            if ($row['received'] === $row['expected'] && $d->isPositive()) {
                                $row['numerator'] = (string) $n->toScale(6);
                                $row['denominator'] = (string) $d->toScale(6);
                                $row['actual'] = (string) $n->multipliedBy(100)->dividedBy($d, 6, RoundingMode::HalfUp);
                            }
                        } else {
                            $values = array_values($accepted->pluck('value')->filter(static fn (mixed $v): bool => $v !== null)->map(static fn (mixed $v): string => (string) $v)->all());
                            $row['received'] = count($values);
                            if ($row['received'] === $row['expected']) {
                                $row['actual'] = $this->reduce($policy->reducer, $values);
                                $row['scalar_sum'] = $row['actual'];
                                $row['scalar_count'] = 1;
                            }
                        }
                    }
                }
                if ($withProvenance && $policy->source === 'contribution' && $row['actual'] !== null) {
                    $row['observations'] = array_values(($validated->get($policy->id) ?? collect())
                        ->sortBy('id')->map(static fn (ContributionCheckin $entry): array => self::observation(
                            'contribution_checkin', $entry->id, $entry->revision, $entry->observed_on->toDateString(), $entry->value, $entry->numerator, $entry->denominator, $entry->contribution_id,
                        ))->values()->all());
                }
                $row['overdue'] = $row['actual'] === null && $last < $today;
                $rows[] = $row;
            }
            while (isset($remaining[$position])) {
                $rows[] = $this->manualRow($remaining[$position++], $withProvenance);
            }
            $series[$indicatorId] = $rows;
        }

        return $series;
    }

    /** @return array{id:string,start:string,end:string,source:string,reducer:string,actual:string|null,numerator:string|null,denominator:string|null,scalar_sum:string|null,scalar_count:int,expected:int,received:int,pending:int,returned:int,overdue:bool,recorded_by:int|null,note:string,observations?:list<Observation>} */
    private function manualRow(Measurement $measurement, bool $withProvenance): array
    {
        $date = $measurement->period_end->toDateString();

        $row = ['id' => 'manual-'.$measurement->id, 'start' => $date, 'end' => $date, 'source' => 'manual', 'reducer' => 'latest', 'actual' => $measurement->actual, 'numerator' => null, 'denominator' => null, 'scalar_sum' => $measurement->actual, 'scalar_count' => 1, 'expected' => 1, 'received' => 1, 'pending' => 0, 'returned' => 0, 'overdue' => false, 'recorded_by' => $withProvenance ? null : $measurement->recorded_by, 'note' => $withProvenance ? '' : ($measurement->note ?? '')];

        return $withProvenance ? $row + ['observations' => [self::manualObservation($measurement)]] : $row;
    }

    /** @return Observation */
    private static function manualObservation(Measurement $measurement): array
    {
        return self::observation('manual_measurement', $measurement->id, null, $measurement->period_end->toDateString(), $measurement->actual);
    }

    /** @return Observation */
    private static function observation(string $kind, int $id, ?int $revision, string $date, ?string $value, ?string $numerator = null, ?string $denominator = null, ?int $sourceId = null): array
    {
        return ['kind' => $kind, 'id' => $id, 'source_id' => $sourceId ?? $id, 'revision' => $revision, 'observed_on' => $date, 'value' => $value, 'numerator' => $numerator, 'denominator' => $denominator];
    }

    /** @param list<int> $policyIds
     * @return Collection<int|string,Collection<int,ContributionCheckin>>
     */
    private function bulkEntries(int $organizationId, array $policyIds, bool $approved): Collection
    {
        $query = ContributionCheckin::query()->join('indicator_source_allocations as a', function ($j): void {
            $j->on('a.organization_id', '=', 'contribution_checkins.organization_id')->on('a.definition_id', '=', 'contribution_checkins.definition_id')->on('a.contribution_id', '=', 'contribution_checkins.contribution_id');
        })->join('indicator_source_periods as p', function ($j): void {
            $j->on('p.organization_id', '=', 'a.organization_id')->on('p.id', '=', 'a.source_period_id')
                ->on('p.period_start', '=', 'contribution_checkins.period_start')->on('p.period_end', '=', 'contribution_checkins.period_end');
        })->where('contribution_checkins.organization_id', $organizationId)->whereIntegerInRaw('p.id', $policyIds);
        if ($approved) {
            $query->where('contribution_checkins.status', 'validated');
        }

        return $query->whereNotExists(function (Builder $newer) use ($approved): void {
            $newer->selectRaw('1')->from('contribution_checkins as newer')
                ->whereColumn('newer.organization_id', 'contribution_checkins.organization_id')
                ->whereColumn('newer.contribution_id', 'contribution_checkins.contribution_id')
                ->whereColumn('newer.definition_id', 'contribution_checkins.definition_id')
                ->whereColumn('newer.period_start', 'contribution_checkins.period_start')
                ->whereColumn('newer.period_end', 'contribution_checkins.period_end')
                ->whereColumn('newer.revision', '>', 'contribution_checkins.revision');
            if ($approved) {
                $newer->where('newer.status', 'validated');
            }
        })->get(['p.id as source_period_id', 'contribution_checkins.id', 'contribution_checkins.contribution_id', 'contribution_checkins.revision', 'contribution_checkins.observed_on', 'contribution_checkins.status', 'contribution_checkins.value', 'contribution_checkins.numerator', 'contribution_checkins.denominator'])->toBase()->groupBy(static fn (ContributionCheckin $e): int => (int) $e->getAttribute('source_period_id'));
    }

    /** @param list<string> $values */
    private function reduce(string $reducer, array $values): string
    {
        $sum = BigDecimal::zero();
        foreach ($values as $value) {
            $sum = $sum->plus($value);
        }

        return (string) match ($reducer) {
            'average' => $sum->dividedBy(count($values), 6, RoundingMode::HalfUp),
            'sum' => $sum->toScale(6),
            default => BigDecimal::of($values[count($values) - 1])->toScale(6),
        };
    }
}
