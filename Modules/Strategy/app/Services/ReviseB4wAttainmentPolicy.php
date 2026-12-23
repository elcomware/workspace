<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\StrategicPlan;

/** A policy-only revision copies the immutable measurement rules, not live indicator definitions. */
final class ReviseB4wAttainmentPolicy
{
    public function __construct(private readonly B4wAnnualPlans $authorization, private readonly AccessControl $permissionWitness, private readonly B4wCompanyEpoch $epoch, private readonly AuditTrail $audit) {}

    /** @param list<string> $thresholds */
    public function handle(Organization $org, Membership $actor, int $planId, int $year, int $expected, array $thresholds, string $reason): int
    {
        $this->authorization->manager($org, $actor);
        if ($year < 1900 || $year > 9999 || $expected < 1 || ! mb_check_encoding($reason, 'UTF-8') || str_contains($reason, chr(0)) || trim($reason) === '' || mb_strlen(trim($reason)) > 500) {
            $this->invalid('Choose a reporting year and record a reason for the threshold revision.');
        }
        try {
            $policy = B4wFivePointPresentation::policy(['method' => B4wFivePointPresentation::METHOD, 'thresholds' => $thresholds]);
        } catch (InvalidArgumentException $e) {
            $this->invalid($e->getMessage());
        }

        return DB::transaction(function () use ($org, $actor, $planId, $year, $expected, $policy, $reason): int {
            $this->permissionWitness->lockGlobalPermission($org, $actor, 'strategy.manage');
            $plan = StrategicPlan::query()->where('organization_id', $org->id)->whereKey($planId)->lockForUpdate()->firstOrFail();
            $this->epoch->bump($org->id, $planId, $year);
            if ($plan->starts->toDateString() > $year.'-01-01' || $plan->ends->toDateString() < $year.'-12-31') {
                $this->invalid('Choose a complete year covered by this strategic plan.');
            }
            $prior = B4wCompanyVersion::query()->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->orderByDesc('revision')->first();
            if ($prior === null || $prior->id !== $expected) {
                $this->invalid('The company rules changed. Refresh and try again.');
            }
            if ($prior->presentation_policy !== null && B4wFivePointPresentation::policy($prior->presentation_policy) === $policy) {
                $this->invalid('Change at least one annual attainment threshold.');
            }
            $anchors = DB::table('b4w_company_anchors')->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->where('version_id', $prior->id)->orderBy('annual_plan_id')->limit(31)->get(['annual_plan_id']);
            $metrics = DB::table('b4w_company_metrics')->where('organization_id', $org->id)->where('version_id', $prior->id)->orderBy('indicator_id')->limit(301)->get(['annual_plan_id', 'indicator_id', 'objective_id']);
            if ($anchors->isEmpty() || $anchors->count() > 30 || $metrics->isEmpty() || $metrics->count() > 300) {
                $this->invalid('Review the annual anchor coverage before publishing.');
            }
            $manager = $this->permissionWitness->lockGlobalPermission($org, $actor, 'strategy.manage');
            $next = B4wCompanyVersion::query()->create([
                'organization_id' => $org->id, 'plan_id' => $planId, 'year' => $year, 'revision' => $prior->revision + 1,
                'previous_id' => $prior->id, 'recorded_by' => $manager->id, 'configuration' => $prior->configuration,
                'available_anchors' => $prior->available_anchors, 'presentation_policy' => $policy, 'presentation_reason' => trim($reason),
            ]);
            DB::table('b4w_company_anchors')->insert($anchors->map(fn ($row): array => ['organization_id' => $org->id, 'plan_id' => $planId, 'year' => $year, 'version_id' => $next->id, 'annual_plan_id' => (int) $row->annual_plan_id])->all());
            foreach ($metrics->chunk(100) as $chunk) {
                DB::table('b4w_company_metrics')->insert($chunk->map(fn ($row): array => ['organization_id' => $org->id, 'version_id' => $next->id, 'annual_plan_id' => (int) $row->annual_plan_id, 'indicator_id' => (int) $row->indicator_id, 'objective_id' => (int) $row->objective_id])->all());
            }
            $this->audit->record($org, $manager, 'strategy.b4w.company_rules_recorded', 'b4w_company_version', $next->id, ['plan_id' => $planId, 'year' => $year, 'revision' => $next->revision, 'indicators' => $metrics->count(), 'anchors' => $anchors->count(), 'kind' => 'attainment_policy']);

            return $next->id;
        }, 3);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['thresholds' => __($message)]);
    }
}
