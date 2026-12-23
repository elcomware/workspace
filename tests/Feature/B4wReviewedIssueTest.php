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
use Modules\Strategy\Services\B4wFivePointPresentation;
use Modules\Strategy\Services\PrepareB4wCompanyReview;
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

it('requires an exact reviewed snapshot for issuance and rejects stale and replayed tokens', function (): void {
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
    $policy = ['method' => B4wFivePointPresentation::METHOD, 'thresholds' => ['1', '2', '3', '4']];
    $version = $plans->record($org, $owner, $plan->id, 2026, null, $rules, $policy);
    $review = app(PrepareB4wCompanyReview::class);
    $publish = app(PublishB4wCompany::class);
    expect(fn () => $review->handle($org, $owner, $plan->id, 2026))->toThrow(ValidationException::class);
    foreach (['100', '100', '12.5'] as $i => $actual) {
        Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metrics[$i]->id, 'period_end' => '2026-12-31', 'actual' => $actual, 'recorded_by' => $owner->id, 'recorded_at' => now()]);
    }
    $prepared = $review->handle($org, $owner, $plan->id, 2026);
    expect($prepared['assessment']['fivePoint']['score'])->toBe('2.50')->and($prepared['previousRevision'])->toBeNull();
    $ordinary = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    expect(fn () => $publish->handleReviewed($org, $ordinary, $plan->id, $prepared['token'], 'Wrong actor'))->toThrow(ValidationException::class);
    Measurement::query()->where('indicator_id', $metrics[2]->id)->update(['actual' => '12.500001']);
    expect(fn () => $publish->handleReviewed($org, $owner, $plan->id, $prepared['token'], 'Same displayed score but stale'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('b4w_company_publications', 0);
    $fresh = $review->handle($org, $owner, $plan->id, 2026);
    $this->travel(11)->minutes();
    expect(fn () => $publish->handleReviewed($org, $owner, $plan->id, $fresh['token'], 'Expired'))->toThrow(ValidationException::class);
    $fresh = $review->handle($org, $owner, $plan->id, 2026);
    $first = $publish->handleReviewed($org, $owner, $plan->id, $fresh['token'], 'Reviewed first issue');
    $snapshot = B4wCompanyPublication::query()->findOrFail($first)->snapshot;
    expect($snapshot['five_point']['score'])->toBe('2.50')
        ->and(fn () => $publish->handleReviewed($org, $owner, $plan->id, $fresh['token'], 'Replay'))->toThrow(ValidationException::class);
    $correction = $review->handle($org, $owner, $plan->id, 2026);
    expect($correction['previousRevision'])->toBe(1);
    $second = $publish->handleReviewed($org, $owner, $plan->id, $correction['token'], 'Reviewed correction');
    expect($second)->not->toBe($first)->and(B4wCompanyPublication::query()->findOrFail($first)->snapshot)->toBe($snapshot);
    $this->assertDatabaseCount('b4w_company_publications', 2);
    $base = '/work/company-publication/strategy/b4w/company/'.$plan->id;
    $this->actingAs($ordinary->user)->postJson($base.'/review', ['year' => 2026])->assertForbidden();
    $this->actingAs($owner->user)->post($base.'/publications', ['token' => 'secret', 'reason' => 'private sentinel'], ['Accept' => 'application/json'])->assertStatus(406)->assertSessionMissing('_old_input.reason');
    $this->postJson($base.'/publications', ['token' => 'tampered', 'reason' => 'Not sent'])->assertUnprocessable();
    $reviewed = $this->postJson($base.'/review', ['year' => 2026])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('previousRevision', 2)->assertJsonMissingPath('assessment.basis');
    $token = $reviewed->json('token');
    $this->actingAs($ordinary->user)->postJson($base.'/publications', ['token' => $token, 'reason' => 'Not authorized'])->assertForbidden();
    $this->actingAs($owner->user)->postJson($base.'/publications', ['token' => $token, 'reason' => 'Reviewed via desk'])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson($base.'/publications', ['token' => $token, 'reason' => 'Replay'])->assertUnprocessable();
    $this->assertDatabaseCount('b4w_company_publications', 3);
    $this->travelBack();
});
