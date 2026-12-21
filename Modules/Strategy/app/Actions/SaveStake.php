<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StakeholderReading;
use Modules\Strategy\Models\StrategicPlan;

/**
 * A stakeholder commitment: what a group expects from an objective, either
 * read from the objective's own measurements or measured separately with its
 * own annual targets. Stored as one interest per year of the objective.
 */
final class SaveStake
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly SaveGoal $goals,
    ) {}

    /**
     * @param  array{group_id: int, goal: string, title: string, source: string, measure: string|null, symbol: string|null, method: string|null, lower: bool, targets: array<int|string, float|int|string|null>}  $data
     */
    public function handle(Organization $organization, Membership $actor, StrategicPlan $plan, ?string $stakeKey, array $data): string
    {
        if (! Stakeholder::query()->where('organization_id', $organization->id)->whereKey($data['group_id'])->exists()) {
            throw ValidationException::withMessages(['group_id' => 'Choose a stakeholder group.']);
        }
        $objectives = $this->goals->thread($organization->id, $plan->id, $data['goal']);
        if ($objectives->isEmpty()) {
            throw ValidationException::withMessages(['goal' => 'Choose an objective of this plan.']);
        }
        $direct = $data['source'] === 'Direct';
        $existing = $stakeKey === null ? collect() : $this->interests($organization->id, $stakeKey);
        if ($stakeKey !== null && $existing->isEmpty()) {
            abort(404);
        }
        $historical = $existing->isNotEmpty() && StakeholderReading::query()
            ->where('organization_id', $organization->id)
            ->whereIn('interest_id', $existing->pluck('id'))
            ->exists();
        /** @var StakeholderInterest|null $locked */
        $locked = $historical ? $existing->first() : null;

        if ($direct && $locked === null && (trim((string) $data['measure']) === '' || trim((string) $data['symbol']) === '')) {
            throw ValidationException::withMessages(['measure' => 'Describe the interest and the way it will be measured.']);
        }

        $key = $stakeKey !== null && Str::isUuid($stakeKey) ? $stakeKey : (string) Str::uuid();

        DB::transaction(function () use ($organization, $actor, $objectives, $existing, $locked, $data, $direct, $key, $stakeKey): void {
            $kept = [];
            foreach ($objectives as $objective) {
                $year = (int) $objective->getAttribute('plan_year');
                $indicator = Indicator::query()->where('organization_id', $organization->id)->where('objective_id', $objective->id)->orderBy('id')->first();
                if (! $indicator instanceof Indicator) {
                    continue;
                }
                $interest = $existing->first(fn (StakeholderInterest $i): bool => $i->indicator_id === $indicator->id)
                    ?? new StakeholderInterest(['organization_id' => $organization->id, 'weight' => '0.0000']);
                $target = $data['targets'][$year] ?? null;
                $interest->fill([
                    'stakeholder_id' => $data['group_id'],
                    'indicator_id' => $indicator->id,
                    'interest' => $data['title'],
                    'stake_key' => $key,
                    'source' => $locked !== null ? $locked->source : ($direct ? 'Direct' : 'Objective'),
                    'measure' => $locked !== null ? $locked->measure : ($direct ? $data['measure'] : null),
                    'symbol' => $locked !== null ? $locked->symbol : ($direct ? $data['symbol'] : null),
                    'method' => $locked !== null ? $locked->method : ($direct ? ($data['method'] ?? 'Latest') : 'Latest'),
                    'lower_is_better' => $locked !== null ? $locked->lower_is_better : ($direct && $data['lower']),
                    'target' => $direct && $target !== null && $target !== '' ? number_format((float) $target, 6, '.', '') : null,
                ])->save();
                $kept[] = $interest->id;
            }
            if ($locked === null) {
                StakeholderInterest::query()->whereIn('id', $existing->pluck('id')->diff($kept))->delete();
            }

            $this->audit->record($organization, $actor, $stakeKey === null ? 'strategy.stake.created' : 'strategy.stake.updated', 'stakeholder_interest', null, [
                'stake' => $key,
                'title' => $data['title'],
            ]);
        });

        return $key;
    }

    /** @return Collection<int, StakeholderInterest> */
    public function interests(int $organizationId, string $stakeKey): Collection
    {
        $query = StakeholderInterest::query()->where('organization_id', $organizationId);
        if (str_starts_with($stakeKey, 'interest-')) {
            $query->whereKey((int) substr($stakeKey, 9));
        } else {
            $query->where('stake_key', $stakeKey);
        }

        return $query->orderBy('id')->get();
    }

    /** The interest of a stake for the year an observation falls in. */
    public function forYear(int $organizationId, string $stakeKey, int $year): ?StakeholderInterest
    {
        return $this->interests($organizationId, $stakeKey)->first(fn (StakeholderInterest $i): bool => $this->sameYear($i, $year));
    }

    private function sameYear(StakeholderInterest $interest, int $year): bool
    {
        return Objective::query()
            ->join('indicators', 'indicators.objective_id', '=', 'objectives.id')
            ->join('annual_plans', 'annual_plans.id', '=', 'objectives.annual_plan_id')
            ->where('indicators.id', $interest->indicator_id)
            ->where('annual_plans.year', $year)
            ->exists();
    }
}
