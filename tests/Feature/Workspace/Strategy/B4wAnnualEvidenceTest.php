<?php

namespace Tests\Feature\Workspace\Strategy;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wPlanVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wAnnualEvidence;
use Modules\Strategy\Services\B4wAnnualPlans;
use Modules\Strategy\Services\IndicatorSourcePolicies;
use Tests\TestCase;

final class B4wAnnualEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_versions_bind_exact_scope_and_preview_only_the_frozen_authoritative_metrics(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22));
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'B4W test', 'b4w-test', 'XOF');
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other tenant', 'b4w-other', 'XOF');
        $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $otherOwner = Membership::query()->where('organization_id', $other->id)->firstOrFail();
        $colleague = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
        $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
        $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Annual plan', 'starts' => '2026-01-01', 'ends' => '2027-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
        $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
        $otherAnnual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2027, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
        $configuration = [];
        $indicators = [];
        foreach (['people', 'process', 'purpose'] as $pillar) {
            $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => $pillar, 'title' => ucfirst($pillar), 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
            $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => ucfirst($pillar).' KPI', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
            $indicators[$pillar] = $metric;
            $configuration[$pillar] = [['key' => $pillar.'-1', 'label' => ['en' => ucfirst($pillar), 'fr' => 'Élément'], 'weight' => 1000000, 'leaves' => [['indicator' => $metric->id, 'weight' => 1000000]]]];
        }

        $plans = app(B4wAnnualPlans::class);
        $read = app(B4wAnnualEvidence::class);
        expect(fn () => $plans->record($org, $colleague, $annual->id, null, $configuration))->toThrow(AuthorizationException::class)
            ->and(fn () => $plans->record($other, $otherOwner, $annual->id, null, $configuration))->toThrow(ModelNotFoundException::class)
            ->and(fn () => $plans->record($org, $owner, $otherAnnual->id, null, $configuration))->toThrow(ValidationException::class);
        $bad = $configuration;
        $bad['purpose'][0]['leaves'] = $configuration['people'][0]['leaves'];
        expect(fn () => $plans->record($org, $owner, $annual->id, null, $bad))->toThrow(ValidationException::class);

        $first = $plans->record($org, $owner, $annual->id, null, $configuration);
        expect(fn () => $plans->record($org, $owner, $annual->id, null, $configuration))->toThrow(ValidationException::class)
            ->and(fn () => $read->preview($other, $otherOwner, $first))->toThrow(ModelNotFoundException::class)
            ->and(fn () => $read->preview($org, $colleague, $first))->toThrow(AuthorizationException::class);
        foreach (['people' => '100', 'purpose' => '12.5'] as $pillar => $actual) {
            Measurement::create(['organization_id' => $org->id, 'indicator_id' => $indicators[$pillar]->id, 'period_end' => '2026-12-21', 'actual' => $actual, 'note' => 'Do not disclose private notes', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        }
        $kr = KeyResult::create(['organization_id' => $org->id, 'objective_id' => $indicators['process']->objective_id, 'title' => 'Actual delivery', 'unit' => '%', 'metric_type' => 'percent', 'target' => 100, 'current_value' => 1, 'direction' => 'increase']);
        app(IndicatorSourcePolicies::class)->configure($org, $owner, $indicators['process']->id, ['period_start' => '2026-12-01', 'period_end' => '2026-12-21', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Use actual delivery']);
        KeyResultCheckin::create(['organization_id' => $org->id, 'key_result_id' => $kr->id, 'recorded_by' => $owner->id, 'observed_on' => '2026-12-21', 'value' => '100']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $preview = $read->preview($org, $owner, $first);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($preview['score']['score'])->toBe('50.00')
            ->and($preview['basis'][$indicators['process']->id]['actual'])->toBe('100.000000')
            ->and($preview['revision'])->toBe(1)
            ->and($preview['period_end'])->toBe('2026-12-31')
            ->and($count)->toBeLessThanOrEqual(15)
            ->and(json_encode($preview))->not->toContain('Do not disclose private notes');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $captured = $read->capture($org, $owner, $first);
        $captureCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($captured['score'])->toBe($preview['score'])
            ->and($captureCount)->toBe($count)
            ->and($preview['basis'][$indicators['people']->id])->not->toHaveKey('observations')
            ->and($captured['basis'][$indicators['people']->id]['observations'][0])->toMatchArray(['kind' => 'manual_measurement', 'value' => '100.000000'])
            ->and($captured['basis'][$indicators['process']->id]['observations'][0])->toMatchArray(['kind' => 'key_result_checkin', 'value' => '100.000000'])
            ->and(json_encode($captured))->not->toContain('Do not disclose private notes');
        expect(fn () => $read->capture($org, $colleague, $first))->toThrow(AuthorizationException::class);
        $indicators['purpose']->update(['target' => '50']);
        $second = $plans->record($org, $owner, $annual->id, $first, $configuration);
        expect($read->preview($org, $owner, $second)['revision'])->toBe(2)
            ->and($read->preview($org, $owner, $first)['score']['score'])->toBe('50.00')
            ->and($read->preview($org, $owner, $second)['score']['score'])->toBe('63.00');
        $saved = B4wPlanVersion::query()->findOrFail($first);
        expect(fn () => $saved->update(['revision' => 99]))->toThrow(\LogicException::class);
        expect(fn () => DB::transaction(fn () => DB::table('b4w_version_indicators')->insert(['organization_id' => $other->id, 'version_id' => $first, 'indicator_id' => $indicators['people']->id])))->toThrow(QueryException::class);

        $scaled = $configuration;
        $scaled['people'][0]['leaves'][0]['weight'] = 730000;
        foreach (range(1, 27) as $i) {
            $metric = $indicators['people']->replicate();
            $metric->name = 'Additional indicator '.$i;
            $metric->save();
            $scaled['people'][0]['leaves'][] = ['indicator' => $metric->id, 'weight' => 10000];
        }
        $wide = $plans->record($org, $owner, $annual->id, $second, $scaled);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $widePreview = $read->preview($org, $owner, $wide);
        $wideCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($widePreview['basis'])->toHaveCount(30)
            ->and($widePreview['score']['score'])->toBeNull()
            ->and($wideCount)->toBe($count);
        // A legacy source can straddle the annual boundary. Its indicator
        // must stay unknown; do not split the source or fall back to manual.
        IndicatorSourcePeriod::create(['organization_id' => $org->id, 'indicator_id' => $indicators['process']->id,
            'period_start' => '2025-12-31', 'period_end' => '2026-01-31', 'source' => 'manual', 'reducer' => 'latest',
            'unit' => '%', 'direction' => 'increase', 'configured_by' => $owner->id, 'reason' => 'Legacy crossing source']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $legacyPreview = $read->preview($org, $owner, $first);
        $legacyCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($legacyPreview['basis'][$indicators['process']->id]['state'])->toBe('unknown')
            ->and($legacyPreview['basis'][$indicators['process']->id]['actual'])->toBeNull()
            ->and($legacyPreview['basis'][$indicators['people']->id]['actual'])->toBe('100.000000')
            ->and($legacyPreview['score']['score'])->toBeNull()
            ->and($legacyCount)->toBe($count);
        $legacyCapture = $read->capture($org, $owner, $first);
        expect($legacyCapture['basis'][$indicators['process']->id]['observations'])->toBe([])
            ->and($legacyCapture['basis'][$indicators['process']->id]['windows'])->toBe([]);
        $indicators['purpose']->update(['unit' => 'orders']);
        expect($read->preview($org, $owner, $first)['score']['score'])->toBeNull();
        $this->travelBack();
    }
}
