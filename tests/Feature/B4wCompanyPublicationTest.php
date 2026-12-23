<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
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

it('publishes a closed consistent company score and appends corrections without mutating history', function () {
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
    $version = $plans->record($org, $owner, $plan->id, 2026, null, $rules);
    $publish = app(PublishB4wCompany::class);
    $nonManager = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    expect(fn () => $publish->handle($org, $nonManager, $plan->id, 2026, $version, null, 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $publish->handle($org, $owner, $plan->id, 2027, $version, null, 'Open year'))->toThrow(ValidationException::class)
        ->and(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version, null, 'Bad'.chr(0).'reason'))->toThrow(ValidationException::class)
        ->and(fn () => DB::transaction(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version, null, 'Nested')))->toThrow(ValidationException::class);

    expect(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version, null, 'Missing'))->toThrow(ValidationException::class);
    foreach (['100', '100', '12.5'] as $i => $actual) {
        Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metrics[$i]->id, 'period_end' => '2026-12-31', 'actual' => $actual, 'note' => 'Private evidence never released', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
    }
    $first = $publish->handle($org, $owner, $plan->id, 2026, $version, null, 'Reviewed annual result');
    $stored = B4wCompanyPublication::query()->findOrFail($first);
    expect($stored->snapshot['score']['score'])->toBe('50.00')
        ->and($stored->snapshot['anchor_coverage']['complete'])->toBeTrue()
        ->and(json_encode($stored->snapshot))->not->toContain('Private evidence never released')
        ->and(fn () => $stored->update(['reason' => 'Overwrite']))->toThrow(LogicException::class)
        ->and(fn () => $stored->delete())->toThrow(LogicException::class)
        ->and(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version, null, 'Stale'))->toThrow(ValidationException::class);
    $scorecardUrl = '/work/company-publication/strategy/b4w/company/'.$plan->id.'?year=2026';
    $this->get($scorecardUrl)->assertRedirect('/login');
    $this->actingAs($nonManager->user)->get($scorecardUrl)->assertForbidden();
    $this->actingAs($owner->user)->get($scorecardUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('strategy/b4w-company-scorecard')->where('mode', 'published')->where('assessment.score', '50.00')
            ->missing('assessment.basis')->missing('assessment.rules')->missing('assessment.anchor_coverage')->etc());
    Measurement::query()->where('indicator_id', $metrics[2]->id)->update(['actual' => '100']);
    $this->get($scorecardUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('assessment.score', '50.00')->etc());
    $this->get($scorecardUrl.'&preview=1')->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'preview')->where('assessment.score', '100.00')->etc());
    $this->get($scorecardUrl.'&preview=1&publication='.$first)->assertUnprocessable();
    $this->get($scorecardUrl.'&publication=999999999')->assertNotFound();
    $this->get(str_replace('year=2026', 'year[]=2026', $scorecardUrl))->assertUnprocessable();

    $version2 = $plans->record($org, $owner, $plan->id, 2026, $version, $rules);
    expect(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version, $first, 'Old rules'))->toThrow(ValidationException::class);
    $second = $publish->handle($org, $owner, $plan->id, 2026, $version2, $first, 'Verified correction');
    expect(B4wCompanyPublication::query()->findOrFail($second)->snapshot['score']['score'])->toBe('100.00')
        ->and($stored->fresh()->snapshot['score']['score'])->toBe('50.00');
    $extra = Unit::create(['organization_id' => $org->id, 'name' => 'New unit', 'code' => 'NEW']);
    AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $extra->id, 'owner_id' => $owner->id]);
    expect(fn () => $publish->handle($org, $owner, $plan->id, 2026, $version2, $second, 'Incomplete coverage'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('b4w_company_publications', 2);
    expect(DB::table('audit_events')->where('action', 'strategy.b4w.company_published')->count())->toBe(2);
    // Verify the two company-specific migrations can be rolled back even
    // with a populated immutable revision chain, and re-applied.
    $publicationMigration = require dirname(__DIR__, 2).'/Modules/Strategy/database/migrations/2026_12_29_000022_create_b4w_company_publications.php';
    $rulesMigration = require dirname(__DIR__, 2).'/Modules/Strategy/database/migrations/2026_12_29_000021_create_b4w_company_scorecards.php';
    $publicationMigration->down();
    $rulesMigration->down();
    $rulesMigration->up();
    $publicationMigration->up();
    $this->assertDatabaseCount('b4w_company_publications', 0);

    $this->travelBack();
});

it('shows only two immutable published summaries and does not infer a year-over-year change', function () {
    $this->travelTo(now()->setDate(2027, 1, 2));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Comparison', 'company-year-comparison', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $visitor = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $visitor->id, 'status' => 'active']);
    $external = User::factory()->create();
    app(BootstrapOrganization::class)->handle($external, 'Outside', 'company-year-outside', 'XOF');
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'CMP', 'name' => 'Comparison unit']);
    $planFor = fn (string $title) => StrategicPlan::create(['organization_id' => $org->id, 'name' => $title, 'starts' => '2025-01-01', 'ends' => '2027-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
    $plan = $planFor('Comparison plan');
    $otherPlan = $planFor('Separate plan');
    $make = function (StrategicPlan $p, int $year, string $actual, bool $publish = true) use ($org, $owner, $unit): array {
        $anchor = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $p->id, 'year' => $year, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
        $rules = [];
        $ids = [];
        foreach (['people', 'process', 'purpose'] as $pillar) {
            $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchor->id, 'pillar' => $pillar, 'title' => ucfirst($pillar), 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => $year.'-12-31', 'level' => 'company']);
            $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => ucfirst($pillar).' KPI', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
            $ids[] = $metric->id;
            $rules[$pillar] = [['key' => $pillar.'-01', 'label' => ['en' => ucfirst($pillar), 'fr' => ucfirst($pillar)], 'weight' => 1000000, 'leaves' => [['indicator' => $metric->id, 'weight' => 1000000, 'domain' => 'strategic', 'function' => 'management']]]];
            Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metric->id, 'period_end' => $year.'-12-31', 'actual' => $actual, 'note' => 'PRIVATE-ANNUAL-EVIDENCE-MARKER', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        }
        $version = app(B4wCompanyPlans::class)->record($org, $owner, $p->id, $year, null, $rules);
        $id = $publish ? app(PublishB4wCompany::class)->handle($org, $owner, $p->id, $year, $version, null, 'PRIVATE-PUBLICATION-REASON-MARKER') : null;

        return [$id, $version, $ids];
    };
    [$older, $olderVersion, $olderMetrics] = $make($plan, 2025, '0');
    [$current] = $make($plan, 2026, '100');
    $make($plan, 2027, '60', false);
    [$unrelated] = $make($otherPlan, 2025, '20');
    Measurement::query()->whereIn('indicator_id', $olderMetrics)->update(['actual' => '60']);
    $correction = app(PublishB4wCompany::class)->handle($org, $owner, $plan->id, 2025, $olderVersion, $older, 'PRIVATE-CORRECTION-REASON-MARKER');
    $base = '/work/'.$org->slug.'/strategy/b4w/company/'.$plan->id;
    $pin = $base.'?year=2026&publication='.$current;
    $pair = $pin.'&compare_publication='.$older;
    $this->actingAs($visitor)->get($pair)->assertForbidden();
    $this->actingAs($external)->get($pair)->assertNotFound();
    $this->actingAs($owner->user)->get($pin)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('annualComparison', null)->has('priorYears', 1)->where('priorYears.0.id', $correction));
    $this->get($pair)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertDontSee('PRIVATE-ANNUAL-EVIDENCE-MARKER')->assertDontSee('PRIVATE-PUBLICATION-REASON-MARKER')
        ->assertDontSee('PRIVATE-CORRECTION-REASON-MARKER')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('annualComparison', [
            'state' => 'unverified',
            'current' => ['id' => $current, 'year' => 2026, 'revision' => 1, 'score' => '100.00', 'scale' => 100, 'pillars' => ['people' => '100.00', 'process' => '100.00', 'purpose' => '100.00'], 'known' => 3, 'configured' => 3],
            'prior' => ['id' => $older, 'year' => 2025, 'revision' => 1, 'score' => '0.00', 'scale' => 100, 'pillars' => ['people' => '0.00', 'process' => '0.00', 'purpose' => '0.00'], 'known' => 3, 'configured' => 3],
        ])->where('movement.state', 'no_prior')->etc());
    $this->get($pin.'&compare_publication='.$correction)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('annualComparison.prior.score', '60.00')->where('annualComparison.prior.revision', 2)->etc());
    $this->get($pin.'&compare_publication='.$current)->assertNotFound();
    $this->get($pin.'&compare_publication='.$unrelated)->assertNotFound();
    $this->get($pin.'&compare_publication[]=1')->assertUnprocessable();
    $this->get($pin.'&compare_publication=9999999999999999999')->assertUnprocessable();
    $this->get($base.'?year=2026&preview=1&compare_publication='.$older)->assertUnprocessable();
    $this->get($base.'?year=2027&publication='.$current.'&compare_publication='.$older)->assertNotFound();
    $this->assertDatabaseCount('b4w_company_publications', 4);
    expect(DB::table('audit_events')->where('action', 'strategy.b4w.company_published')->count())->toBe(4);
    $this->travelBack();
});
