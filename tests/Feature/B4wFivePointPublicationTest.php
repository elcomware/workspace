<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\B4wCompanyScorecardView;
use Modules\Strategy\Services\B4wFivePointPresentation;
use Modules\Strategy\Services\PublishB4wCompany;
use Tests\TestCase;

uses(TestCase::class);

// This action deliberately owns the outer transaction. Prepare a fresh
// test database without the transaction wrapper; the unrelated application's
// full rollback is not part of this test.
beforeEach(function () {
    $this->artisan('migrate:fresh')->assertExitCode(0);
});
afterEach(function () {
    RefreshDatabaseState::$migrated = false;
});

it('freezes explicit five-point annual policy and preserves legacy and classified publications', function () {
    $this->travelTo(now()->setDate(2027, 1, 2));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Publication', 'company-publication', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Company plan', 'starts' => '2026-01-01', 'ends' => '2027-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
    $anchors = [];
    foreach (['DIR', 'OPS'] as $code) {
        $unit = Unit::create(['organization_id' => $org->id, 'name' => $code, 'code' => $code]);
        $anchors[] = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
    }
    $rules = [];
    $metrics = [];
    foreach (['people', 'process', 'purpose'] as $i => $pillar) {
        $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchors[$i === 2 ? 1 : 0]->id, 'pillar' => $pillar, 'title' => ucfirst($pillar), 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
        $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => ucfirst($pillar).' KPI', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
        $metrics[] = $metric;
        $rules[$pillar] = [['key' => $pillar.'-01', 'label' => ['en' => ucfirst($pillar), 'fr' => 'Élément'], 'weight' => 1000000, 'leaves' => [['indicator' => $metric->id, 'weight' => 1000000, 'domain' => 'strategic', 'function' => 'management']]]];
    }
    $plans = app(B4wCompanyPlans::class);
    $publish = app(PublishB4wCompany::class);
    $legacy = $plans->record($org, $owner, $plan->id, 2026, null, $rules);
    $method = B4wFivePointPresentation::METHOD;
    $policy = ['method' => $method, 'thresholds' => ['1', '2', '3', '4']];
    expect(fn () => $plans->record($org, $owner, $plan->id, 2026, $legacy, $rules, ['method' => $method, 'thresholds' => ['1', '2', '2', '4']]))->toThrow(ValidationException::class);
    foreach (['100', '100', '12.5'] as $i => $actual) {
        Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metrics[$i]->id, 'period_end' => '2026-12-31', 'actual' => $actual, 'recorded_by' => $owner->id, 'recorded_at' => now()]);
    }
    $first = $publish->handle($org, $owner, $plan->id, 2026, $legacy, null, 'Legacy reviewed');
    $legacySnapshot = B4wCompanyPublication::query()->findOrFail($first)->snapshot;
    expect($legacySnapshot)->not->toHaveKey('five_point');
    $versionA = $plans->record($org, $owner, $plan->id, 2026, $legacy, $rules, $policy);
    expect(fn () => $plans->record($org, $owner, $plan->id, 2026, $versionA, $rules))->toThrow(ValidationException::class);
    $second = $publish->handle($org, $owner, $plan->id, 2026, $versionA, $first, 'Explicit policy');
    $original = B4wCompanyPublication::query()->findOrFail($second)->snapshot;
    expect($original['five_point']['score'])->toBe('2.50')
        ->and($original['five_point']['attainment_level'])->toBe(1)
        ->and($original['five_point']['thresholds'])->toBe(['1.0000', '2.0000', '3.0000', '4.0000']);
    $versionB = $plans->record($org, $owner, $plan->id, 2026, $versionA, $rules, ['method' => $method, 'thresholds' => ['0.5', '2', '3', '4']]);
    $third = $publish->handle($org, $owner, $plan->id, 2026, $versionB, $second, 'Corrected explicit policy');
    $new = B4wCompanyPublication::query()->findOrFail($third)->snapshot;

    $view = app(B4wCompanyScorecardView::class);
    expect($view->project($legacySnapshot)['fivePoint'])->toBeNull()
        ->and($view->project($new)['fivePoint']['score'])->toBe('2.50')
        ->and($view->project($new)['fivePoint']['attainmentLevel'])->toBe(2)
        ->and($view->project($new)['fivePoint']['limitingPillars'])->toBe(['purpose']);
    expect($new['five_point']['score'])->toBe('2.50')->and($new['five_point']['attainment_level'])->toBe(2)
        ->and(B4wCompanyPublication::query()->findOrFail($second)->snapshot)->toBe($original)
        ->and(B4wCompanyPublication::query()->findOrFail($first)->snapshot)->toBe($legacySnapshot);
    $this->travelBack();
});
