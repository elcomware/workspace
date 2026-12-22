<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\IndicatorMetricGuard;

/**
 * Creates or updates a multi-year objective: one objective per year of the
 * strategic plan (in the unit's annual plan for that year), threaded by
 * goal_key, each with one indicator carrying that year's target.
 */
final class SaveGoal
{
    public function __construct(private readonly AuditTrail $audit, private readonly IndicatorMetricGuard $guard) {}

    /**
     * @param  array{title: string, audience: string|null, area: string, unit_id: int, owner_id: int, measure: string, symbol: string, method: string, baseline: float, lower: bool, annual: array<int|string, array{target: float|int|string, task: string}>}  $data
     */
    public function handle(Organization $organization, Membership $actor, StrategicPlan $plan, ?string $goalKey, array $data): string
    {
        $years = range((int) $plan->starts->format('Y'), (int) $plan->ends->format('Y'));
        foreach ($years as $year) {
            $entry = $data['annual'][$year] ?? null;
            if ($entry === null || trim($entry['task']) === ''
                || ($data['lower'] ? (float) $entry['target'] >= $data['baseline'] : (float) $entry['target'] <= $data['baseline'])) {
                throw ValidationException::withMessages(['annual' => 'Each annual target must improve on the baseline in the chosen direction. Add an action for every year.']);
            }
        }
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Choose a member of this organisation.']);
        }

        $key = $goalKey === null || ! Str::isUuid($goalKey) ? (string) Str::uuid() : $goalKey;

        DB::transaction(function () use ($organization, $actor, $plan, $key, $years, $data, $goalKey): void {
            $existing = $goalKey === null ? collect() : $this->thread($organization->id, $plan->id, $goalKey);
            if ($goalKey !== null && $existing->isEmpty()) {
                abort(404);
            }

            foreach ($years as $year) {
                $annualPlan = AnnualPlan::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'year' => $year, 'unit_id' => $data['unit_id']],
                    ['owner_id' => $actor->id],
                );
                $objective = $existing->first(fn (Objective $o): bool => (int) $o->getAttribute('plan_year') === $year)
                    ?? new Objective(['organization_id' => $organization->id, 'goal_key' => $key, 'weight' => '0.0000', 'parent_id' => null]);
                $previousIndicators = $objective->exists
                    ? Indicator::query()->where('organization_id', $organization->id)->where('objective_id', $objective->id)->orderBy('id')->lockForUpdate()->get()
                    : collect();
                if ($objective->exists) {
                    $objective->refresh();
                }
                $previousIndicator = $previousIndicators->first();
                $objectiveMoved = $objective->annual_plan_id !== $annualPlan->id || $objective->pillar !== strtolower($data['area']);
                if ($objectiveMoved) {
                    foreach ($previousIndicators as $attached) {
                        $this->guard->ensureUnchanged($attached, [], true);
                    }
                }
                if ($previousIndicator !== null) {
                    $this->guard->ensureUnchanged($previousIndicator, ['unit' => $data['symbol'], 'direction' => $data['lower'] ? 'decrease' : 'increase', 'method' => $data['method']]);
                }
                $objective->fill([
                    'annual_plan_id' => $annualPlan->id,
                    'pillar' => strtolower($data['area']),
                    'title' => $data['title'],
                    'owner_id' => $data['owner_id'],
                    'due_on' => $year.'-12-31',
                    'goal_key' => $key,
                    'audience' => $data['audience'],
                    'milestone' => trim($data['annual'][$year]['task']),
                ]);
                $objective->setRawAttributes(array_diff_key($objective->getAttributes(), array_flip(['plan_id', 'plan_year', 'plan_unit_id'])));
                $objective->save();

                $indicator = $previousIndicator ?? new Indicator(['organization_id' => $organization->id, 'objective_id' => $objective->id, 'cadence' => 'annual']);
                $indicator->fill([
                    'name' => $data['measure'],
                    'unit' => $data['symbol'],
                    'baseline' => number_format($data['baseline'], 6, '.', ''),
                    'target' => number_format((float) $data['annual'][$year]['target'], 6, '.', ''),
                    'direction' => $data['lower'] ? 'decrease' : 'increase',
                    'method' => $data['method'],
                ])->save();
            }

            $this->audit->record($organization, $actor, $goalKey === null ? 'strategy.goal.created' : 'strategy.goal.updated', 'objective', null, [
                'goal' => $key,
                'title' => $data['title'],
            ]);
        });

        return $key;
    }

    /** @return Collection<int, Objective> */
    public function thread(int $organizationId, int $planId, string $goalKey): Collection
    {
        $query = Objective::query()
            ->where('objectives.organization_id', $organizationId)
            ->whereNull('objectives.archived_at')
            ->join('annual_plans', 'annual_plans.id', '=', 'objectives.annual_plan_id')
            ->where('annual_plans.plan_id', $planId);

        if (str_starts_with($goalKey, 'objective-')) {
            $query->where('objectives.id', (int) substr($goalKey, 10));
        } else {
            $query->where('objectives.goal_key', $goalKey);
        }

        return $query->get(['objectives.*', 'annual_plans.year as plan_year']);
    }
}
