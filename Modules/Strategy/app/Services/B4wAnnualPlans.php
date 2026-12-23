<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wPlanVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\StrategicPlan;

/** Records immutable measurement rules for one existing annual-plan anchor. */
final class B4wAnnualPlans
{
    public function __construct(private readonly ContributionScope $scope, private readonly B4wScorer $scorer, private readonly AuditTrail $audit) {}

    public function manager(Organization $org, Membership $actor): Membership
    {
        [$member, $admin] = $this->scope->actor($org, $actor);
        if (! $admin) {
            throw new AuthorizationException;
        }

        return $member;
    }

    /** @param array<string,mixed> $configuration */
    public function record(Organization $org, Membership $actor, int $annualId, ?int $expectedPreviousId, array $configuration): int
    {
        $this->manager($org, $actor);
        $validated = $this->validate($configuration);
        $ids = [];
        foreach ($validated as $elements) {
            foreach ($elements as $element) {
                foreach ($element['leaves'] as $leaf) {
                    $id = (int) $leaf['indicator'];
                    if (isset($ids[$id]) || count($ids) >= 300) {
                        $this->invalid('Choose no more than 300 different indicators.');
                    }
                    $ids[$id] = true;
                }
            }
        }

        return DB::transaction(function () use ($org, $actor, $annualId, $expectedPreviousId, $validated, $ids): int {
            $annual = AnnualPlan::query()->where('organization_id', $org->id)->whereKey($annualId)->lockForUpdate()->firstOrFail();
            $plan = StrategicPlan::query()->where('organization_id', $org->id)->whereKey($annual->plan_id)->firstOrFail();
            $start = $annual->year.'-01-01';
            $end = $annual->year.'-12-31';
            if ($start < $plan->starts->toDateString() || $end > $plan->ends->toDateString()) {
                $this->invalid('Choose an annual reporting window fully covered by its strategic plan.');
            }
            $previous = B4wPlanVersion::query()->where('organization_id', $org->id)->where('annual_plan_id', $annualId)->orderByDesc('revision')->first();
            if ($previous?->id !== $expectedPreviousId) {
                $this->invalid('The annual plan changed. Refresh before recording another version.');
            }
            $indicators = $this->scopeIndicators($org->id, $annualId, array_keys($ids))->orderBy('indicators.id')->lockForUpdate()->get()->keyBy('id');
            if ($indicators->count() !== count($ids)) {
                $this->invalid('Choose indicators from this exact annual plan.');
            }
            $frozen = $scoreInput = [];
            foreach ($validated as $pillar => $elements) {
                foreach ($elements as $element) {
                    $leaves = $scoreLeaves = [];
                    foreach ($element['leaves'] as $leaf) {
                        $indicator = $indicators->get((int) $leaf['indicator']);
                        if ($indicator === null) {
                            $this->invalid('Choose indicators from this exact annual plan.');
                        }
                        $pin = ['indicator' => $indicator->id, 'weight' => (int) $leaf['weight'], 'direction' => $indicator->direction, 'baseline' => $indicator->baseline, 'target' => $indicator->target];
                        $leaves[] = $pin + ['objective' => $indicator->objective_id, 'method' => $indicator->method, 'unit' => $indicator->unit];
                        $scoreLeaves[] = $pin + ['actual' => null];
                    }
                    $frozen[$pillar][] = ['key' => $element['key'], 'label' => $element['label'], 'weight' => (int) $element['weight'], 'leaves' => $leaves];
                    $scoreInput[$pillar][] = ['weight' => (int) $element['weight'], 'leaves' => $scoreLeaves];
                }
            }
            try {
                $this->scorer->score($scoreInput);
            } catch (InvalidArgumentException $e) {
                $this->invalid($e->getMessage());
            }

            $manager = $this->manager($org, $actor);
            $version = B4wPlanVersion::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'annual_plan_id' => $annualId, 'previous_id' => $expectedPreviousId,
                'revision' => ($previous->revision ?? 0) + 1, 'period_start' => $start, 'period_end' => $end, 'configuration' => $frozen, 'recorded_by' => $manager->id]);
            foreach (array_chunk(array_keys($ids), 100) as $chunk) {
                DB::table('b4w_version_indicators')->insert(array_map(static fn (int $id): array => ['organization_id' => $org->id, 'version_id' => $version->id, 'indicator_id' => $id], $chunk));
            }
            $this->audit->record($org, $manager, 'strategy.b4w.rules_recorded', 'b4w_plan_version', $version->id, ['annual_plan_id' => $annualId, 'revision' => $version->revision, 'indicators' => count($ids)]);

            return $version->id;
        }, 3);
    }

    /** @param list<int> $ids
     * @return Builder<Indicator>
     */
    public function scopeIndicators(int $organizationId, int $annualId, array $ids): Builder
    {
        return Indicator::query()->where('organization_id', $organizationId)->whereIntegerInRaw('id', $ids)
            ->whereHas('objective', fn (Builder $q) => $q->where('organization_id', $organizationId)->where('annual_plan_id', $annualId)->whereNull('archived_at'));
    }

    /** @param array<string,mixed> $configuration
     * @return array<string,list<array{key:string,label:array{en:string,fr:string},weight:int|string,leaves:list<array{indicator:int|string,weight:int|string}>}>>
     */
    private function validate(array $configuration): array
    {
        return Validator::make(['configuration' => $configuration], [
            'configuration' => ['required', 'array:people,process,purpose', 'required_array_keys:people,process,purpose'],
            'configuration.*' => ['required', 'array', 'list', 'max:100'],
            'configuration.*.*' => ['required', 'array:key,label,weight,leaves'],
            'configuration.*.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/D', 'distinct:strict'],
            'configuration.*.*.label' => ['required', 'array:en,fr', 'required_array_keys:en,fr'],
            'configuration.*.*.label.*' => ['required', 'string', 'max:120'],
            'configuration.*.*.weight' => ['required', 'integer', 'between:1,1000000'],
            'configuration.*.*.leaves' => ['required', 'array', 'list', 'max:100'],
            'configuration.*.*.leaves.*' => ['required', 'array:indicator,weight'],
            'configuration.*.*.leaves.*.indicator' => ['required', 'integer', 'min:1'],
            'configuration.*.*.leaves.*.weight' => ['required', 'integer', 'between:1,1000000'],
        ])->validate()['configuration'];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['configuration' => __($message)]);
    }
}
