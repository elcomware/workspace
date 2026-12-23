<?php

namespace Modules\Strategy\Services;

use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\OfferResult;
use Modules\Strategy\Models\OfferStrategy;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StakeholderReading;
use Modules\Strategy\Models\StrategicPlan;

/**
 * Loads an organisation's strategy in the planning desk's shape: plans,
 * multi-year objectives ("goals", one objective per annual plan threaded by
 * goal_key), their measurements, the stakeholder register and offer
 * positioning. Plain arrays, ready for Inertia and for the scorecard.
 *
 * @phpstan-type AnnualEntry array{year: int, target: float|null, task: string, objectiveId: int|null, indicatorId: int|null, actual: float|null, baseline: float|null, lower: bool, measure: string, symbol: string, method: string}
 * @phpstan-type Goal array{id: string, planId: int, title: string, area: string, unitId: int, owner: int, measure: string, symbol: string, audience: string, baseline: float, lower: bool, method: string, annual: list<AnnualEntry>}
 * @phpstan-type Update array{id: string, goalId: string, date: string, value: float, by: int|null, note: string, source: string}
 * @phpstan-type Plan array{id: int, name: string, start: int, end: int, approach: string, intent: string}
 * @phpstan-type Stake array{id: string, groupId: int, goalId: string, title: string, source: string, measure: string, symbol: string, method: string, lower: bool, targets: list<array{year: int, value: float|null}>}
 * @phpstan-type Reading array{id: int, stakeId: string, by: int, date: string, value: float, note: string}
 * @phpstan-type State array{plans: list<Plan>, goals: list<Goal>, updates: list<Update>, stakeholders: array{groups: list<array{id: int, name: string}>, stakes: list<Stake>, readings: list<Reading>}, positions: list<array{id: int, planId: int, offer: int, approach: string, reason: string}>, checks: list<array{id: int, offer: int, planId: int, date: string, quality: float, revenue: float, cost: float, note: string, by: int|null}>}
 */
final class PlanningState
{
    public const AREAS = ['People', 'Process', 'Purpose'];

    public const APPROACHES = ['Differentiation', 'Cost leadership', 'Focused differentiation', 'Cost focus'];

    public const METHODS = ['Latest', 'Average', 'Total'];

    public function __construct(private readonly AuthoritativeIndicatorReadings $readings) {}

    /** @return State */
    public function load(int $organizationId, bool $includeOffers = true, ?IndicatorReportingSnapshot $snapshot = null): array
    {
        $snapshot ??= IndicatorReportingSnapshot::load($organizationId, $this->readings);
        abort_unless($snapshot->organizationId === $organizationId, 403);
        $plans = StrategicPlan::query()->where('organization_id', $organizationId)->orderByDesc('id')->get();

        $objectives = $snapshot->objectives;

        $indicators = $snapshot->indicators->groupBy('objective_id');

        $goals = [];
        $indicatorGoal = [];
        $indicatorYears = [];
        foreach ($objectives as $objective) {
            $key = $objective->goal_key ?? 'objective-'.$objective->id;
            $year = (int) $objective->getAttribute('plan_year');
            $indicator = $indicators->get($objective->id)?->first();
            if ($indicator instanceof Indicator) {
                $indicatorGoal[$indicator->id] = $key;
                $indicatorYears[$indicator->id] = $year;
            }
            if (! isset($goals[$key])) {
                $goals[$key] = [
                    'id' => $key,
                    'planId' => (int) $objective->getAttribute('plan_id'),
                    'title' => $objective->title,
                    'area' => ucfirst($objective->pillar),
                    'unitId' => (int) $objective->getAttribute('plan_unit_id'),
                    'owner' => $objective->owner_id,
                    'measure' => $indicator instanceof Indicator ? $indicator->name : '',
                    'symbol' => $indicator instanceof Indicator ? $indicator->unit : '',
                    'audience' => $objective->audience ?? '',
                    'baseline' => $indicator instanceof Indicator ? (float) $indicator->baseline : 0.0,
                    'lower' => $indicator instanceof Indicator && $indicator->direction === 'decrease',
                    'method' => $indicator instanceof Indicator ? $indicator->method : 'Latest',
                    'years' => [],
                ];
            }
            $goals[$key]['years'][$year] = [
                'year' => $year,
                'target' => $indicator instanceof Indicator ? (float) $indicator->target : null,
                'task' => $objective->milestone ?? '',
                'objectiveId' => $objective->id,
                'indicatorId' => $indicator?->id,
                'actual' => $indicator instanceof Indicator ? $snapshot->actual($indicator, $year.'-01-01', $year.'-12-31') : null,
                'baseline' => $indicator instanceof Indicator ? (float) $indicator->baseline : null,
                'lower' => $indicator instanceof Indicator && $indicator->direction === 'decrease',
                'measure' => $indicator instanceof Indicator ? $indicator->name : '',
                'symbol' => $indicator instanceof Indicator ? $indicator->unit : '',
                'method' => $indicator instanceof Indicator ? $indicator->method : 'Latest',
            ];
        }

        $planYears = [];
        foreach ($plans as $plan) {
            $planYears[$plan->id] = range((int) $plan->starts->format('Y'), (int) $plan->ends->format('Y'));
        }

        $goalList = [];
        foreach ($goals as $goal) {
            $annual = [];
            foreach ($planYears[$goal['planId']] ?? array_keys($goal['years']) as $year) {
                $annual[] = $goal['years'][$year] ?? ['year' => $year, 'target' => null, 'task' => '', 'objectiveId' => null, 'indicatorId' => null, 'actual' => null, 'baseline' => null, 'lower' => $goal['lower'], 'measure' => $goal['measure'], 'symbol' => $goal['symbol'], 'method' => $goal['method']];
            }
            unset($goal['years']);
            $goal['annual'] = $annual;
            $goalList[] = $goal;
        }

        $updates = [];
        foreach ($indicatorGoal as $indicatorId => $goalId) {
            foreach ($snapshot->rows($indicatorId) as $row) {
                if ($row['actual'] === null || $row['end'] > $snapshot->asOf || (int) substr($row['end'], 0, 4) !== $indicatorYears[$indicatorId]) {
                    continue;
                }
                $updates[] = [
                    'id' => $row['id'],
                    'goalId' => $goalId,
                    'date' => $row['end'],
                    'value' => (float) $row['actual'],
                    'by' => $row['recorded_by'],
                    'note' => $row['note'],
                    'source' => $row['source'],
                ];
            }
        }
        usort($updates, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']) ?: strcmp($a['id'], $b['id']));

        return [
            'plans' => array_values($plans->map(static fn (StrategicPlan $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'start' => (int) $p->starts->format('Y'),
                'end' => (int) $p->ends->format('Y'),
                'approach' => $p->approach,
                'intent' => $p->purpose,
            ])->all()),
            'goals' => $goalList,
            'updates' => $updates,
            'stakeholders' => $this->register($organizationId, $indicatorGoal, $indicatorYears),
            'positions' => $includeOffers ? array_values(OfferStrategy::query()->where('organization_id', $organizationId)->orderBy('id')->get()
                ->map(static fn (OfferStrategy $s): array => [
                    'id' => $s->id, 'planId' => $s->plan_id, 'offer' => $s->offer_id,
                    'approach' => $s->positioning, 'reason' => $s->rationale,
                ])->all()) : [],
            'checks' => $includeOffers ? array_values(OfferResult::query()
                ->where('offer_results.organization_id', $organizationId)
                ->join('offer_strategies', 'offer_strategies.id', '=', 'offer_results.strategy_id')
                ->orderBy('offer_results.period_end')
                ->get(['offer_results.*', 'offer_strategies.offer_id as offer_id', 'offer_strategies.plan_id as plan_id'])
                ->map(static fn (OfferResult $r): array => [
                    'id' => $r->id,
                    'offer' => (int) $r->getAttribute('offer_id'),
                    'planId' => (int) $r->getAttribute('plan_id'),
                    'date' => $r->period_end->toDateString(),
                    'quality' => (float) $r->quality,
                    'revenue' => (float) $r->sales,
                    'cost' => (float) $r->cost,
                    'note' => $r->note ?? '',
                    'by' => $r->recorded_by,
                ])->all()) : [],
        ];
    }

    /**
     * @param  array<int, string>  $indicatorGoal
     * @param  array<int, int>  $indicatorYears
     * @return array{groups: list<array{id: int, name: string}>, stakes: list<Stake>, readings: list<Reading>}
     */
    private function register(int $organizationId, array $indicatorGoal, array $indicatorYears): array
    {
        $groups = array_values(Stakeholder::query()->where('organization_id', $organizationId)->whereNull('archived_at')->orderBy('id')->get()
            ->map(static fn (Stakeholder $s): array => ['id' => $s->id, 'name' => $s->name])->all());

        $interests = StakeholderInterest::query()->where('organization_id', $organizationId)->orderBy('id')->get();

        $stakes = [];
        $interestStake = [];
        foreach ($interests as $interest) {
            $goalId = $indicatorGoal[$interest->indicator_id] ?? null;
            if ($goalId === null) {
                continue;
            }
            $key = $interest->stake_key ?? 'interest-'.$interest->id;
            $interestStake[$interest->id] = $key;
            $stakes[$key] ??= [
                'id' => $key,
                'groupId' => $interest->stakeholder_id,
                'goalId' => $goalId,
                'title' => $interest->interest,
                'source' => $interest->source === 'Direct' ? 'Direct' : 'Objective',
                'measure' => $interest->measure ?? '',
                'symbol' => $interest->symbol ?? '',
                'method' => $interest->method,
                'lower' => $interest->lower_is_better,
                'targets' => [],
            ];
            $stakes[$key]['targets'][] = [
                'year' => (int) ($indicatorYears[$interest->indicator_id] ?? 0),
                'value' => $interest->target === null ? null : (float) $interest->target,
            ];
        }
        foreach ($stakes as &$stake) {
            usort($stake['targets'], static fn (array $a, array $b): int => $a['year'] <=> $b['year']);
        }
        unset($stake);

        $readings = [];
        foreach (StakeholderReading::query()->where('organization_id', $organizationId)->orderBy('observed_on')->orderBy('id')->get() as $r) {
            if (! isset($interestStake[$r->interest_id])) {
                continue;
            }
            $readings[] = [
                'id' => $r->id,
                'stakeId' => $interestStake[$r->interest_id],
                'by' => $r->recorded_by,
                'date' => $r->observed_on->toDateString(),
                'value' => (float) $r->value,
                'note' => $r->note,
            ];
        }

        return ['groups' => $groups, 'stakes' => array_values($stakes), 'readings' => $readings];
    }

    /**
     * The annual result of a goal: the year's records reduced by the goal's
     * method, and progress from baseline (0%) to the year's target (100%).
     *
     * @param  Goal  $goal
     * @return array{actual: float|null, progress: int|null, target: float|null, lower:bool, measure:string, symbol:string}
     */
    public static function annualResult(array $goal, int $year): array
    {
        $actual = $target = $baseline = null;
        $lower = $goal['lower'];
        $measure = $goal['measure'];
        $symbol = $goal['symbol'];
        foreach ($goal['annual'] as $a) {
            if ($a['year'] === $year) {
                $target = $a['target'];
                $actual = $a['actual'];
                $baseline = $a['baseline'];
                $lower = $a['lower'];
                $measure = $a['measure'];
                $symbol = $a['symbol'];
            }
        }
        $progress = $actual === null || $target === null || $baseline === null || $target === $baseline
            ? null
            : (int) round(($actual - $baseline) * 100 / ($target - $baseline));

        return ['actual' => $actual, 'progress' => $progress, 'target' => $target, 'lower' => $lower, 'measure' => $measure, 'symbol' => $symbol];
    }

    /** @param  list<float>  $values */
    public static function reduce(string $method, array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        return match ($method) {
            'Average' => array_sum($values) / count($values),
            'Total' => array_sum($values),
            default => $values[count($values) - 1],
        };
    }

    /**
     * Met / Shortfall / Unreported for one stakeholder commitment in a year.
     *
     * @param  State  $state
     * @param  Stake  $stake
     */
    public static function stakeStatus(array $state, array $stake, int $year): string
    {
        return self::stakeResult($state, $stake, $year)['status'];
    }

    /**
     * @param  State  $state
     * @param  Stake  $stake
     * @return array{actual:float|null,target:float|null,status:string}
     */
    public static function stakeResult(array $state, array $stake, int $year): array
    {
        $goal = null;
        foreach ($state['goals'] as $g) {
            if ($g['id'] === $stake['goalId']) {
                $goal = $g;
            }
        }
        if ($goal === null) {
            return ['actual' => null, 'target' => null, 'status' => 'Unreported'];
        }
        $linked = $stake['source'] === 'Objective';
        $values = [];
        $target = null;
        if ($linked) {
            $result = self::annualResult($goal, $year);
            $actual = $result['actual'];
            $target = $result['target'];
            $lower = $result['lower'];
        } else {
            foreach ($state['stakeholders']['readings'] as $r) {
                if ($r['stakeId'] === $stake['id'] && (int) substr($r['date'], 0, 4) === $year) {
                    $values[] = $r['value'];
                }
            }
            foreach ($stake['targets'] as $t) {
                if ($t['year'] === $year) {
                    $target = $t['value'];
                }
            }
            $actual = self::reduce($stake['method'], $values);
            $lower = $stake['lower'];
        }
        if ($actual === null || $target === null) {
            return ['actual' => $actual, 'target' => $target, 'status' => 'Unreported'];
        }
        $gap = round(($lower ? $target - $actual : $actual - $target) * 1e8) / 1e8;

        return ['actual' => $actual, 'target' => $target, 'status' => $gap >= 0 ? 'Met' : 'Shortfall'];
    }
}
