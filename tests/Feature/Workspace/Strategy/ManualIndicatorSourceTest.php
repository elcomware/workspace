<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Actions\ImportKpiMeasurementsCsv;
use Modules\Strategy\Actions\RecordManualIndicatorReading;
use Modules\Strategy\Actions\SaveGoal;
use Modules\Strategy\Actions\SaveObjectiveOkr;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\AuthoritativeIndicatorReadings;
use Modules\Strategy\Services\IndicatorReportingSnapshot;
use Modules\Strategy\Services\IndicatorSourcePolicies;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('refuses manual writes through both routes or CSV for a configured source but preserves manual windows', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Manual sources', 'manual-sources', 'XOF');
    $founder = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $root = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $founder->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $root->id, 'owner_id' => $founder->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Safe workplace', 'owner_id' => $founder->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company', 'goal_key' => '127124e2-6cb8-4de2-a8c5-aa85319f5760']);
    $indicator = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Compliance', 'unit' => '%', 'baseline' => '30', 'target' => '65', 'direction' => 'increase', 'cadence' => 'monthly']);
    $kr = KeyResult::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'title' => 'KR', 'unit' => '%', 'metric_type' => 'percent', 'target' => 65, 'current_value' => 99, 'direction' => 'increase']);
    $source = app(IndicatorSourcePolicies::class);
    $source->configure($org, $founder, $indicator->id, ['period_start' => '2026-12-01', 'period_end' => '2026-12-20', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Use recorded KR']);
    $secondKpi = $indicator->replicate();
    $secondKpi->name = 'Second measure';
    $secondKpi->save();
    expect(fn () => $source->configure($org, $founder, $secondKpi->id, ['period_start' => '2026-12-01', 'period_end' => '2026-12-20', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Duplicate source']))->toThrow(ValidationException::class);
    for ($i = 0; $i < 26; $i++) {
        KeyResult::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'title' => 'Candidate '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'unit' => '%', 'metric_type' => 'percent', 'target' => 65, 'current_value' => 0, 'direction' => 'increase']);
    }
    $choices = '/work/'.$org->slug.'/strategy/kpis/'.$secondKpi->id.'/source-choices?'.http_build_query(['source' => 'key_result', 'reducer' => 'latest', 'period_start' => '2026-12-01', 'period_end' => '2026-12-20']);
    $this->actingAs($user)->getJson($choices)->assertOk()->assertJsonCount(25, 'items')->assertJsonPath('more', true)->assertJsonMissing(['id' => $kr->id]);
    $this->getJson($choices.'&page=2')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('more', false);
    $writer = app(RecordManualIndicatorReading::class);
    expect(fn () => $writer->handle($org, $founder, $indicator->id, '2026-12-01', '5', 'Start'))->toThrow(ValidationException::class);
    expect(fn () => $writer->handle($org, $founder, $indicator->id, '2026-12-20', '5', 'End'))->toThrow(ValidationException::class);
    $this->actingAs($user)->postJson('/work/'.$org->slug.'/strategy/kpis/'.$indicator->id.'/readings', ['date' => '2026-12-10', 'value' => 88, 'note' => 'Manual'])->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->postJson('/work/'.$org->slug.'/strategy/measurements', ['plan_id' => $plan->id, 'goal' => '127124e2-6cb8-4de2-a8c5-aa85319f5760', 'date' => '2026-12-15', 'value' => 90, 'note' => 'Manual'])->assertUnprocessable()->assertJsonValidationErrors('date');
    $result = app(ImportKpiMeasurementsCsv::class)->handle($org, $founder, "indicator,date,value,note\n{$indicator->id},2026-12-20,99,Blocked\n{$indicator->id},2026-12-21,0,Allowed");
    expect($result['imported'])->toBe(1)->and($result['skipped'])->toBe(1)->and($result['errors'][0])->toContain('configured result source');
    expect(Measurement::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect($writer->handle($org, $founder, $indicator->id, '2026-12-21', '12.345678', 'Correction')->actual)->toBe('12.345678');
    expect(fn () => $source->configure($org, $founder, $indicator->id, ['period_start' => '2026-12-21', 'period_end' => '2026-12-22', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Blocked historical overlap']))->toThrow(ValidationException::class);
    $average = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Manual average', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly', 'method' => 'Average']);
    $source->configure($org, $founder, $average->id, ['period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'source' => 'manual', 'reducer' => 'average', 'reason' => 'Reporting window']);
    $writer->handle($org, $founder, $average->id, '2026-11-01', '30', 'First observation');
    $writer->handle($org, $founder, $average->id, '2026-11-20', '70', 'Second observation');
    $writer->handle($org, $founder, $average->id, '2026-12-01', '20', 'Third observation');
    $snapshot = IndicatorReportingSnapshot::load($org->id, app(AuthoritativeIndicatorReadings::class));
    expect($snapshot->rows($average->id)[0]['scalar_count'])->toBe(2)
        ->and($snapshot->rows($average->id)[0]['scalar_sum'])->toBe('100.000000')
        ->and($snapshot->actual($average, '2026-01-01', '2026-12-31'))->toBe(40.0);
    $this->travelBack();
});

it('protects secondary attached indicators from shared objective scope changes', function () {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Scope guards', 'scope-guards', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
    $other = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS']);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $member->id]);
    $data = ['title' => 'Safe workplace', 'audience' => null, 'area' => 'purpose', 'unit_id' => $unit->id, 'owner_id' => $member->id, 'measure' => 'Compliance', 'symbol' => '%', 'method' => 'latest', 'baseline' => 30.0, 'lower' => false, 'annual' => [2026 => ['target' => 65, 'task' => 'Improve compliance']]];
    $goals = app(SaveGoal::class);
    $key = $goals->handle($org, $member, $plan, null, $data);
    $objective = $goals->thread($org->id, $plan->id, $key)->first();
    expect($objective)->toBeInstanceOf(Objective::class);
    $secondary = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Secondary', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'annual']);
    app(IndicatorSourcePolicies::class)->configure($org, $member, $secondary->id, ['period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'source' => 'manual', 'reducer' => 'latest', 'reason' => 'Historical policy']);
    expect(fn () => $goals->handle($org, $member, $plan, $key, array_replace($data, ['unit_id' => $other->id])))->toThrow(ValidationException::class);
    expect(fn () => $goals->handle($org, $member, $plan, $key, array_replace($data, ['area' => 'people'])))->toThrow(ValidationException::class);
    expect(fn () => app(SaveObjectiveOkr::class)->handle($org, $member, $objective, ['plan_id' => $plan->id, 'title' => 'Moved', 'unit_id' => $other->id, 'owner_id' => $member->id]))->toThrow(ValidationException::class);
    expect($objective->refresh()->pillar)->toBe('purpose')->and($objective->annualPlan->unit_id)->toBe($unit->id);
    $goals->handle($org, $member, $plan, $key, array_replace($data, ['title' => 'Renamed']));
    expect($objective->refresh()->title)->toBe('Renamed');
});

it('rechecks active membership inside the locked manual writer for every caller', function () {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Revoked writer', 'revoked-writer', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $member->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $unit->id, 'owner_id' => $member->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'purpose', 'title' => 'Safe workplace', 'owner_id' => $member->id, 'weight' => '100', 'due_on' => '2026-12-31']);
    $indicator = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'owner_id' => $member->id, 'name' => 'Compliance', 'unit' => '%', 'baseline' => '30', 'target' => '65', 'direction' => 'increase', 'cadence' => 'monthly']);
    $this->mock(AccessControl::class)->shouldReceive('activeMembership')->times(3)->andReturnNull();
    foreach (['kpi', 'goal', 'csv'] as $scope) {
        expect(fn () => app(RecordManualIndicatorReading::class)->handle($org, $member, $indicator->id, '2026-12-01', '42', 'Stale membership', scope: $scope))->toThrow(HttpException::class);
    }
    expect(Measurement::query()->where('organization_id', $org->id)->count())->toBe(0);
});
