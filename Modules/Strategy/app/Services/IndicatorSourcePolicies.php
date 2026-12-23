<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\ContributionDefinition;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourceAllocation;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\StrategicContribution;

/** Explicit, immutable authority for one indicator and one reporting window. */
final class IndicatorSourcePolicies
{
    public function __construct(private readonly ContributionScope $scopes, private readonly AuditTrail $audit, private readonly ContributionReportingWindows $windows = new ContributionReportingWindows) {}

    /** @param array<string,mixed> $data */
    public function configure(Organization $organization, Membership $actor, int $indicatorId, array $data): IndicatorSourcePeriod
    {
        [, $admin] = $this->scopes->actor($organization, $actor);
        if (! $admin) {
            throw new AuthorizationException;
        }
        if (array_diff(array_keys($data), ['period_start', 'period_end', 'source', 'reducer', 'definition_ids', 'key_result_id', 'reason']) !== []) {
            $this->invalid('Remove unsupported source fields.');
        }
        $valid = Validator::make($data, [
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'source' => ['required', 'in:manual,key_result,contribution'],
            'reducer' => ['required', 'in:latest,sum,average,single,ratio'],
            'definition_ids' => ['required_if:source,contribution', 'prohibited_unless:source,contribution', 'array', 'min:1', 'max:100'],
            'definition_ids.*' => ['integer', 'min:1', 'distinct'],
            'key_result_id' => ['required_if:source,key_result', 'prohibited_unless:source,key_result', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1500'],
        ])->validate();
        if (! in_array($valid['reducer'], match ($valid['source']) {
            'manual' => ['latest', 'sum', 'average'],
            'key_result' => ['latest'],
            default => ['single', 'sum', 'ratio'],
        }, true)) {
            $this->invalid('Choose a calculation compatible with this source.');
        }

        return DB::transaction(function () use ($organization, $actor, $indicatorId, $valid): IndicatorSourcePeriod {
            $indicator = Indicator::query()->where('organization_id', $organization->id)->whereKey($indicatorId)->lockForUpdate()->firstOrFail();
            $objective = $indicator->objective()->where('organization_id', $organization->id)->whereNull('archived_at')->with('annualPlan')->firstOrFail();
            $start = $valid['period_start'];
            $end = $valid['period_end'];
            $year = (string) $objective->annualPlan->year;
            if (substr($start, 0, 4) !== $year || substr($end, 0, 4) !== $year) {
                $this->invalid('Use dates within this annual objective.');
            }
            if (IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->exists()) {
                $this->invalid('A source is already configured for this reporting window.');
            }
            if ($valid['source'] !== 'manual' && Measurement::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)->whereDate('period_end', '>=', $start)->whereDate('period_end', '<=', $end)->exists()) {
                $this->invalid('This window already has manual readings.');
            }
            IndicatorSourceCompatibility::assertCompatible($indicator, $year, $valid['source'], $valid['reducer']);
            $allocations = [];
            if ($valid['source'] === 'key_result') {
                $kr = KeyResult::query()->where('organization_id', $organization->id)->where('objective_id', $indicator->objective_id)->whereKey($valid['key_result_id'])->lockForUpdate()->first();
                if ($kr === null || $kr->unit !== $indicator->unit || $kr->direction !== $indicator->direction) {
                    $this->invalid('Choose a key result with the same objective, unit and direction.');
                }
                if (IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('key_result_id', $kr->id)
                    ->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->exists()) {
                    $this->invalid('This key result already supplies a reporting window.');
                }
            } elseif ($valid['source'] === 'contribution') {
                $allocations = $this->allocations($organization, $indicator, array_values(array_map('intval', $valid['definition_ids'])), $valid['reducer'], $start, $end);
            }
            // Authorization is rechecked after waiting on the indicator lock and validating scope.
            [$member, $admin] = $this->scopes->actor($organization, $actor);
            if (! $admin) {
                throw new AuthorizationException;
            }
            $period = IndicatorSourcePeriod::create([
                'organization_id' => $organization->id, 'indicator_id' => $indicatorId,
                'period_start' => $start, 'period_end' => $end, 'source' => $valid['source'],
                'reducer' => $valid['reducer'], 'key_result_id' => $valid['key_result_id'] ?? null,
                'unit' => $indicator->unit, 'direction' => $indicator->direction,
                'configured_by' => $member->id, 'reason' => trim($valid['reason']),
            ]);
            foreach ($allocations as $allocation) {
                IndicatorSourceAllocation::create($allocation + ['organization_id' => $organization->id, 'source_period_id' => $period->id]);
            }
            $this->audit->record($organization, $member, 'strategy.indicator.source.configured', 'indicator_source_period', $period->id, ['indicator_id' => $indicatorId, 'source' => $period->source, 'reducer' => $period->reducer, 'period_start' => $start, 'period_end' => $end, 'allocated' => count($allocations)]);

            return $period;
        }, 3);
    }

    /** @param list<int> $ids
     * @return list<array{contribution_id:int,definition_id:int,result_key:string}>
     */
    private function allocations(Organization $organization, Indicator $indicator, array $ids, string $reducer, string $start, string $end): array
    {
        if ($reducer === 'single' && count($ids) !== 1) {
            $this->invalid('Choose exactly one contribution for a single result.');
        }
        $versions = ContributionDefinition::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->where('status', 'validated')->get();
        if ($versions->count() !== count($ids)) {
            $this->invalid('Choose validated contribution definitions.');
        }
        $records = StrategicContribution::query()->where('organization_id', $organization->id)->whereIn('id', $versions->pluck('contribution_id'))->get()->keyBy('id');
        $kind = $reducer === 'ratio' ? 'ratio' : 'scalar';
        $scope = null;
        $keys = [];
        $subjects = [];
        $allocations = [];
        foreach ($versions as $version) {
            $record = $records->get((int) $version->getAttribute('contribution_id'));
            if (! $record instanceof StrategicContribution || $record->relationship !== 'candidate_result' || $record->indicator_id !== $indicator->id || $record->objective_id !== $indicator->objective_id
                || $version->unit !== $indicator->unit || $version->direction !== $indicator->direction || $version->measurement_kind !== $kind
                || $version->starts->toDateString() > $start || $version->ends->toDateString() < $end) {
                $this->invalid('Choose compatible candidate results that cover this reporting window.');
            }
            if ($scope !== null && $scope !== $record->scope) {
                $this->invalid('Use one non-overlapping level of contributions.');
            }
            $scope = $record->scope;
            $key = $scope.':'.($record->subjectId() ?? 'organization');
            if (isset($keys[$key])) {
                $this->invalid('Each result can be counted only once.');
            }
            $keys[$key] = true;
            $subjects[] = $record->subjectId();
            $allocations[] = ['contribution_id' => $record->id, 'definition_id' => $version->id, 'result_key' => $key];
        }
        // Team memberships can overlap between dated anchors; fail closed for multiple teams.
        if ($scope === 'team' && count($subjects) > 1) {
            $this->invalid('Use a single team result or disjoint business unit results.');
        }
        // Scope facts are dated anchors; do not claim continuous membership between anchors.
        foreach (array_unique([$start, $end, now()->toDateString()]) as $date) {
            $facts = $this->scopes->facts($organization->id, $date);
            foreach ($subjects as $subject) {
                if (! $this->scopes->exists($facts, $scope, $subject)) {
                    $this->invalid('A result is not assigned throughout the selected scope anchors.');
                }
                if ($scope === 'unit' && $subject !== null) {
                    foreach ($subjects as $other) {
                        if ($other !== null && $other !== $subject && $this->scopes->withinUnit($facts, $other, $subject)) {
                            $this->invalid('A parent and its child cannot both count toward the same result.');
                        }
                    }
                }
            }
        }

        // Reject overlapping/ancestor scopes before acquiring multiple root locks.
        // Root identities and validated version contents are immutable.
        $definitionIds = array_column($allocations, 'definition_id', 'contribution_id');
        StrategicContribution::query()->where('organization_id', $organization->id)->whereIntegerInRaw('id', array_keys($definitionIds))
            ->orderBy('id')->lockForUpdate()->get();
        $this->windows->assertUsableMany($organization->id, $definitionIds, $start, $end);

        return $allocations;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => __($message)]);
    }
}
