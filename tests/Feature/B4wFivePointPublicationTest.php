<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\B4wCompanyScorecardView;
use Modules\Strategy\Services\B4wFivePointPresentation;
use Modules\Strategy\Services\PrepareB4wCompanyReview;
use Modules\Strategy\Services\PublishB4wCompany;
use Modules\Strategy\Services\ReviseB4wAttainmentPolicy;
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
    expect(fn () => $publish->handle($org, $owner, $plan->id, 2026, $versionA, $first, 'No review'))->toThrow(ValidationException::class);
    $reviewer = app(PrepareB4wCompanyReview::class);
    $second = $publish->handleReviewed($org, $owner, $plan->id, $reviewer->handle($org, $owner, $plan->id, 2026)['token'], 'Explicit policy');
    $original = B4wCompanyPublication::query()->findOrFail($second)->snapshot;
    expect($original['five_point']['score'])->toBe('2.50')
        ->and($original['five_point']['attainment_level'])->toBe(1)
        ->and($original['five_point']['thresholds'])->toBe(['1.0000', '2.0000', '3.0000', '4.0000']);
    $originalVersion = B4wCompanyVersion::query()->findOrFail($versionA);
    // Threshold-only revision must not silently capture altered live targets.
    $metrics[0]->update(['target' => '200']);
    $reviser = app(ReviseB4wAttainmentPolicy::class);
    $versionB = $reviser->handle($org, $owner, $plan->id, 2026, $versionA, ['0.5', '2', '3', '4'], 'Reviewed boundaries');
    $revisedVersion = B4wCompanyVersion::query()->findOrFail($versionB);
    expect($revisedVersion->configuration)->toBe($originalVersion->configuration)
        ->and($revisedVersion->available_anchors)->toBe($originalVersion->available_anchors)
        ->and(fn () => $reviser->handle($org, $owner, $plan->id, 2026, $versionA, ['1', '2', '3', '4'], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $reviser->handle($org, $owner, $plan->id, 2026, $versionB, ['0.5', '2', '3', '4'], 'No change'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('b4w_company_versions', 3);
    $third = $publish->handleReviewed($org, $owner, $plan->id, $reviewer->handle($org, $owner, $plan->id, 2026)['token'], 'Corrected explicit policy');
    $new = B4wCompanyPublication::query()->findOrFail($third)->snapshot;

    $view = app(B4wCompanyScorecardView::class);
    expect($view->project($legacySnapshot)['fivePoint'])->toBeNull()
        ->and($view->project($new)['fivePoint']['score'])->toBe('2.50')
        ->and($view->project($new)['fivePoint']['attainmentLevel'])->toBe(2)
        ->and($view->project($new)['fivePoint']['limitingPillars'])->toBe(['purpose']);
    expect($new['five_point']['score'])->toBe('2.50')->and($new['five_point']['attainment_level'])->toBe(2)
        ->and(B4wCompanyPublication::query()->findOrFail($second)->snapshot)->toBe($original)
        ->and(B4wCompanyPublication::query()->findOrFail($first)->snapshot)->toBe($legacySnapshot);
    $screen = '/work/company-publication/strategy/b4w/company/'.$plan->id.'?year=2026';
    $this->withoutVite();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($owner->user)->get($screen.'&publication='.$first)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('movement.state', 'no_prior'));
    $firstQueries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'b4w_company_publications'))->count();
    DB::disableQueryLog();
    $this->get($screen.'&publication='.$third)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('movement.state', 'methodology_changed'));
    $this->get($screen.'&preview=1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('movement', null));
    // Correct evidence with identical period/method/rules. Only a new immutable revision changes.
    Measurement::query()->where('indicator_id', $metrics[2]->id)->where('organization_id', $org->id)->sole()->update(['actual' => '25', 'note' => 'Synthetic private correction']);
    $fourth = $publish->handleReviewed($org, $owner, $plan->id, $reviewer->handle($org, $owner, $plan->id, 2026)['token'], 'Corrected observation');
    DB::enableQueryLog();
    DB::flushQueryLog();
    $response = $this->get($screen.'&publication='.$fourth)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('movement.state', 'comparable')->where('movement.priorRevision', 3)->where('movement.currentRevision', 4)
        ->where('movement.overallBefore', '2.50')->where('movement.overallAfter', '3.15')
        ->where('movement.pillars.purpose.delta', '12.500000')
        ->where('movement.metrics.0.actualDelta', '12.5')->where('movement.metrics.0.pillarDelta', '12.500000')->missing('movement.metrics.0.observations'));
    $comparisonQueries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'b4w_company_publications'))->count();
    DB::disableQueryLog();
    expect($comparisonQueries)->toBe($firstQueries + 1);
    expect(json_encode($response->inertiaProps()['movement'], JSON_THROW_ON_ERROR))->not->toContain('Synthetic private correction', 'provenance', 'observations');
    expect(B4wCompanyPublication::query()->findOrFail($third)->snapshot)->toBe($new);
    $endpoint = '/work/company-publication/strategy/b4w/company/'.$plan->id.'/attainment-policy';
    $payload = ['year' => 2026, 'expected' => $versionB, 'thresholds' => ['0.6', '2', '3', '4'], 'reason' => 'Confidential synthetic policy review sentinel'];
    $ordinary = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $this->actingAs($ordinary->user)->get($screen.'&publication='.$fourth)->assertForbidden();
    $this->postJson($endpoint, $payload)->assertForbidden();
    $this->actingAs($owner->user)->post($endpoint, $payload, ['Accept' => 'application/json'])->assertStatus(406)->assertSessionMissing('_old_input.reason');
    $this->postJson($endpoint, [...$payload, 'expected' => $versionA])->assertUnprocessable();
    $this->postJson($endpoint, [...$payload, 'thresholds' => ['0.6', '2', '2', '4']])->assertUnprocessable();
    $response = $this->postJson($endpoint, $payload)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    $newPolicy = B4wCompanyVersion::query()->findOrFail($response->json('id'));
    expect($newPolicy->configuration)->toBe($originalVersion->configuration)
        ->and($newPolicy->presentation_policy['thresholds'])->toBe(['0.6000', '2.0000', '3.0000', '4.0000'])
        ->and($newPolicy->presentation_reason)->toBe('Confidential synthetic policy review sentinel')
        ->and(json_encode($newPolicy))->not->toContain('Confidential synthetic policy review sentinel')
        ->and(json_encode(DB::table('audit_events')->where('action', 'strategy.b4w.company_rules_recorded')->get()))->not->toContain('Confidential synthetic policy review sentinel')
        ->and(B4wCompanyPublication::query()->findOrFail($third)->snapshot)->toBe($new);
    $this->travelBack();
});
