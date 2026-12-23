<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Strategy\Actions\RecordManualIndicatorReading;
use Modules\Strategy\Actions\SaveKeyResult;
use Modules\Strategy\Actions\SaveKpi;
use Modules\Strategy\Actions\SaveStrategyReview;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StrategicContribution;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\AuthoritativeIndicatorReadings;
use Modules\Strategy\Services\ContributionCheckins;
use Modules\Strategy\Services\ContributionDefinitions;
use Modules\Strategy\Services\ContributionReportingWindows;
use Modules\Strategy\Services\ContributionScope;
use Modules\Strategy\Services\ContributionWorkspace;
use Modules\Strategy\Services\DirectionDashboardData;
use Modules\Strategy\Services\IndicatorSourcePolicies;
use Modules\Strategy\Services\PlanningState;

it('uses an explicit disjoint validated contribution source and never counts pending corrections or manual readings twice', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Rollup', 'rollup', 'XOF');
    $founder = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $member = fn () => Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $reviewer = $member();
    $outsider = $member();
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $founder, ['member_id' => $reviewer->id, 'role_id' => $role->id]);
    $root = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
    $first = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS', 'parent_id' => $root->id]);
    $second = Unit::create(['organization_id' => $org->id, 'name' => 'Delivery', 'code' => 'DEL', 'parent_id' => $root->id]);
    $child = Unit::create(['organization_id' => $org->id, 'name' => 'Cleaning', 'code' => 'CLN', 'parent_id' => $first->id]);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $founder->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $root->id, 'owner_id' => $founder->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Safe workplace', 'owner_id' => $founder->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
    $indicator = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Compliance', 'unit' => '%', 'baseline' => '30', 'target' => '65', 'direction' => 'increase', 'cadence' => 'monthly']);
    $definitions = app(ContributionDefinitions::class);
    $definition = ['title' => 'Inspection', 'baseline' => '30', 'target' => '65', 'unit' => '%', 'direction' => 'increase', 'starts' => '2026-12-01', 'ends' => '2026-12-31', 'method' => 'Signed checklist', 'measurement_kind' => 'ratio'];
    $candidate = function (Unit $unit, string $relationship = 'candidate_result') use ($org, $founder, $reviewer, $objective, $indicator, $definitions, $definition) {
        $record = $definitions->propose($org, $founder, ['objective_id' => $objective->id, 'indicator_id' => $indicator->id, 'relationship' => $relationship, 'definition' => $definition, 'scope' => 'unit', 'subject_id' => $unit->id]);
        $definitions->submit($org, $founder, $record->id, 1);

        return $definitions->decide($org, $reviewer, $record->id, 1, 'validated', 'Confirmed');
    };
    $a = $candidate($first);
    $b = $candidate($second);
    $duplicate = $candidate($first);
    $descendant = $candidate($child);
    $support = $candidate($second, 'supporting');
    $policies = app(IndicatorSourcePolicies::class);
    $reader = app(AuthoritativeIndicatorReadings::class);
    $start = '2026-12-01';
    $end = '2026-12-20';
    $configure = ['period_start' => $start, 'period_end' => $end, 'source' => 'contribution', 'reducer' => 'ratio', 'definition_ids' => [$a->id, $b->id], 'reason' => 'Disjoint departmental checklist totals'];
    expect($reader->period($org, $indicator->id, $start, $end)['source'])->toBe('manual')
        ->and($reader->period($org, $indicator->id, $start, $end)['actual'])->toBeNull();
    expect(fn () => $policies->configure($org, $outsider, $indicator->id, $configure))->toThrow(AuthorizationException::class);
    foreach ([[$a->id, $a->id], [$a->id, $duplicate->id], [$a->id, $descendant->id], [$a->id, $support->id]] as $ids) {
        expect(fn () => $policies->configure($org, $founder, $indicator->id, array_replace($configure, ['definition_ids' => $ids])))->toThrow(ValidationException::class);
    }
    // A second authorization check runs after source validation and the indicator lock.
    $control = Mockery::mock(AccessControl::class);
    $control->shouldReceive('activeMembership')->twice()->andReturn($founder, null);
    $control->shouldReceive('effectivePermissionCodes')->once()->andReturn(['strategy.manage']);
    $revoked = new IndicatorSourcePolicies(new ContributionScope(app(ReviewStaffDirectory::class), app(ReviewScopeDirectory::class), $control), app(AuditTrail::class));
    expect(fn () => $revoked->configure($org, $founder, $indicator->id, $configure))->toThrow(AuthorizationException::class);
    expect(DB::table('indicator_source_periods')->where('organization_id', $org->id)->count())->toBe(0);
    $endpoint = '/work/'.$org->slug.'/strategy/kpis/'.$indicator->id;
    $query = http_build_query(['source' => 'contribution', 'reducer' => 'ratio', 'period_start' => $start, 'period_end' => $end]);
    $oversized = '/work/'.$org->slug.'/strategy/kpis/9999999999999999999999999999999';
    $this->actingAs($founder->user)->getJson($oversized.'/source-choices?'.$query)->assertNotFound();
    $this->postJson($oversized.'/source-periods', $configure)->assertNotFound();

    $this->actingAs($outsider->user)->getJson($endpoint.'/source-choices?'.$query)->assertForbidden();
    $this->postJson($endpoint.'/source-periods', $configure)->assertForbidden();
    $this->actingAs($founder->user)->getJson($endpoint.'/source-choices?'.$query)->assertOk()->assertJsonPath('more', false)->assertJsonFragment(['id' => $a->id])->assertJsonMissing(['id' => $support->id]);
    $this->postJson($endpoint.'/source-periods', $configure + ['unsupported' => true])->assertUnprocessable();
    $this->from('/work/'.$org->slug.'/strategy?section=kpis')->post($endpoint.'/source-periods', $configure)->assertRedirect();
    $policy = IndicatorSourcePeriod::query()->where('organization_id', $org->id)->where('indicator_id', $indicator->id)->firstOrFail();
    expect(fn () => $policy->update(['reducer' => 'sum']))->toThrow(LogicException::class);
    expect(fn () => $policies->configure($org, $founder, $indicator->id, array_replace($configure, ['period_end' => '2026-12-21'])))->toThrow(ValidationException::class);
    expect(fn () => $reader->period($org, $indicator->id, $start, '2026-12-21'))->toThrow(ValidationException::class);
    $blank = $reader->period($org, $indicator->id, $start, $end);
    expect($blank['actual'])->toBeNull()->and($blank['expected'])->toBe(2)->and($blank['received'])->toBe(0);
    $checkins = app(ContributionCheckins::class);
    $entry = ['period_start' => $start, 'period_end' => $end, 'observed_on' => $end, 'kind' => 'ratio', 'numerator' => '9', 'denominator' => '10', 'note' => 'Private checklist note'];
    $newRevision = $definitions->revise($org, $founder, (int) $a->getAttribute('contribution_id'), 1, array_replace($definition, ['title' => 'Inspection revision']));
    $definitions->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $newRevision->revision);
    $newRevision = $definitions->decide($org, $reviewer, (int) $a->getAttribute('contribution_id'), $newRevision->revision, 'validated', 'Confirmed');
    expect(fn () => $checkins->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $newRevision->id, 0, $entry))->toThrow(ValidationException::class);
    $projection = app(ContributionWorkspace::class)->read($org, $founder, 'all', 1, (int) $a->getAttribute('contribution_id'));
    expect($projection['detail']['pending_windows'][0]['definition']['definition_id'])->toBe($a->id);

    expect(fn () => $checkins->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $a->id, 0, array_replace($entry, ['period_start' => '2026-12-02'])))->toThrow(ValidationException::class);
    expect(fn () => $policies->configure($org, $founder, $indicator->id, array_replace($configure, ['period_start' => '2026-12-21', 'period_end' => '2026-12-22'])))->toThrow(ValidationException::class);
    expect(fn () => app(RecordManualIndicatorReading::class)->handle($org, $founder, $indicator->id, '2026-12-21', '20', 'Missing ratio evidence'))->toThrow(ValidationException::class);
    $ae = $checkins->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $a->id, 0, $entry);
    expect($reader->period($org, $indicator->id, $start, $end)['pending'])->toBe(1);
    $checkins->decide($org, $reviewer, $ae->id, 'validated', 'Checked');
    expect($reader->period($org, $indicator->id, $start, $end)['actual'])->toBeNull();
    $be = $checkins->submit($org, $founder, (int) $b->getAttribute('contribution_id'), $b->id, 0, array_replace($entry, ['numerator' => '45', 'denominator' => '90']));
    $checkins->decide($org, $reviewer, $be->id, 'validated', 'Checked');
    $result = $reader->period($org, $indicator->id, $start, $end);
    expect($result['actual'])->toBe('54.000000')->and($result['numerator'])->toBe('54.000000')->and($result['denominator'])->toBe('100.000000')->and($result['received'])->toBe(2)
        ->and(json_encode($result))->not->toContain('Private checklist note');
    $group = Stakeholder::create(['organization_id' => $org->id, 'name' => 'Clients', 'kind' => 'group']);
    StakeholderInterest::create(['organization_id' => $org->id, 'stakeholder_id' => $group->id, 'indicator_id' => $indicator->id, 'interest' => 'Safe spaces', 'source' => 'Objective', 'target' => null, 'weight' => '0']);
    $direction = app(DirectionDashboardData::class)->forOrganization($org, $founder);
    $item = collect($direction['direction']['annualKpis'])->firstWhere('id', $indicator->id);
    expect($item['actual'])->toBe(54.0)->and($item['quarterlyActuals']['Q4'])->toBe(54.0)
        ->and($item['measurements'][0]['by'])->toBeNull()->and($item['sourceWindows'][0]['received'])->toBe(2)
        ->and(json_encode($direction))->not->toContain('Private checklist note');
    $commitment = collect($direction['direction']['stakeholderProfiles'])->firstWhere('id', $group->id)['stakes'][0];
    expect($commitment['actual'])->toBe(54.0)->and($commitment['target'])->toBe(65.0)->and($commitment['year'])->toBe(2026);
    $state = app(PlanningState::class)->load($org->id);
    expect(PlanningState::annualResult($state['goals'][0], 2026)['actual'])->toBe(54.0)
        ->and(PlanningState::stakeStatus($state, $state['stakeholders']['stakes'][0], 2026))->toBe('Shortfall');
    $agenda = app(SaveStrategyReview::class)->buildSuggestedAgenda($org->id, $plan->id);
    expect(collect($agenda)->firstWhere('ref_id', $indicator->id)['notes'])->toContain('Actual 54');
    $correction = $checkins->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $a->id, 1, array_replace($entry, ['numerator' => '0']));
    expect($reader->period($org, $indicator->id, $start, $end)['actual'])->toBe('54.000000');
    $checkins->decide($org, $reviewer, $correction->id, 'returned', 'Recheck');
    expect($reader->period($org, $indicator->id, $start, $end)['actual'])->toBe('54.000000');
    $corrected = $checkins->submit($org, $founder, (int) $a->getAttribute('contribution_id'), $a->id, 2, array_replace($entry, ['numerator' => '0']));
    $checkins->decide($org, $reviewer, $corrected->id, 'validated', 'Confirmed zero');
    expect($reader->period($org, $indicator->id, $start, $end)['actual'])->toBe('45.000000');
    // Future integration will prevent manual writes; the projection itself must already exclude them.
    Measurement::create(['organization_id' => $org->id, 'indicator_id' => $indicator->id, 'period_end' => $end, 'actual' => '99', 'recorded_by' => $founder->id, 'recorded_at' => now()]);
    expect($reader->period($org, $indicator->id, $start, $end)['actual'])->toBe('45.000000');
    expect(fn () => $policies->configure($org, $founder, $indicator->id, array_replace($configure, ['period_start' => '2026-12-21', 'period_end' => '2026-12-22', 'reducer' => 'sum'])))->toThrow(ValidationException::class);
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign rollup', 'foreign-rollup', 'XOF');
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->firstOrFail();
    expect(fn () => $policies->configure($org, $foreignActor, $indicator->id, $configure))->toThrow(AuthorizationException::class);
    expect(fn () => $reader->period($foreign, $indicator->id, $start, $end))->toThrow(ModelNotFoundException::class);
    // A new period can select a recorded KR; changing mutable KR current_value cannot change it.
    $kr = KeyResult::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'title' => 'KR', 'unit' => '%', 'metric_type' => 'percent', 'target' => 65, 'current_value' => 99, 'direction' => 'increase']);
    expect(fn () => $policies->configure($org, $founder, $indicator->id, ['period_start' => '2026-12-21', 'period_end' => '2026-12-22', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Use recorded KR']))->toThrow(ValidationException::class);
    // Existing legacy mixed source history is still read honestly, never silently blended.
    IndicatorSourcePeriod::create(['organization_id' => $org->id, 'indicator_id' => $indicator->id, 'period_start' => '2026-12-21', 'period_end' => '2026-12-22', 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'unit' => '%', 'direction' => 'increase', 'configured_by' => $founder->id, 'reason' => 'Synthetic legacy mixed history']);
    expect($reader->period($org, $indicator->id, '2026-12-21', '2026-12-22')['actual'])->toBeNull();
    foreach ([['2026-12-22', '0'], ['2026-12-21', '12']] as [$date, $value]) {
        KeyResultCheckin::create(['organization_id' => $org->id, 'key_result_id' => $kr->id, 'recorded_by' => $founder->id, 'observed_on' => $date, 'value' => $value]);
    }
    expect($reader->period($org, $indicator->id, '2026-12-21', '2026-12-22')['actual'])->toBe('0.000000');
    $krChanges = ['title' => 'Changed name', 'unit' => 'USD', 'metric_type' => 'percent', 'baseline' => 30, 'target' => 65, 'direction' => 'increase'];
    expect(fn () => app(SaveKeyResult::class)->handle($org, $founder, $objective, $kr, $krChanges))->toThrow(ValidationException::class);
    $krChanges['unit'] = '%';
    expect(app(SaveKeyResult::class)->handle($org, $founder, $objective, $kr, $krChanges)->title)->toBe('Changed name');
    expect($reader->period($org, $indicator->id, '2026-12-21', '2026-12-22')['actual'])->toBe('0.000000');
    $kpi = ['objective_id' => $objective->id, 'name' => 'Compliance', 'unit' => 'USD', 'cadence' => 'monthly', 'direction' => 'increase', 'method' => $indicator->refresh()->method, 'baseline' => 30, 'target' => 65];
    expect(fn () => app(SaveKpi::class)->handle($org, $founder, $indicator, $kpi))->toThrow(ValidationException::class);
    $kpi['unit'] = '%';
    expect(app(SaveKpi::class)->handle($org, $founder, $indicator, $kpi)->unit)->toBe('%');
    $rows = $reader->series($org->id, [$indicator->id], '2026-01-01', '2026-12-31')[$indicator->id];
    expect($rows)->toHaveCount(2)->and($rows[0]['actual'])->toBe('45.000000')->and($rows[0]['numerator'])->toBe('45.000000')->and($rows[0]['denominator'])->toBe('100.000000')
        ->and($rows[1]['actual'])->toBe('0.000000')->and(json_encode($rows))->not->toContain('Private checklist note');
    $traced = $reader->series($org->id, [$indicator->id], '2026-01-01', '2026-12-31', true)[$indicator->id];
    $krCheckin = KeyResultCheckin::query()->where('organization_id', $org->id)->where('key_result_id', $kr->id)->whereDate('observed_on', '2026-12-22')->firstOrFail();
    expect($rows[0])->not->toHaveKey('observations')
        ->and(collect($traced[0]['observations'])->pluck('id')->sort()->values()->all())->toBe(collect([$corrected->id, $be->id])->sort()->values()->all())
        ->and(collect($traced[0]['observations'])->firstWhere('id', $corrected->id))->toMatchArray(['kind' => 'contribution_checkin', 'source_id' => $corrected->contribution_id, 'revision' => $corrected->revision, 'numerator' => '0.000000', 'denominator' => '10.000000'])
        ->and($traced[1]['observations'])->toBe([['kind' => 'key_result_checkin', 'id' => $krCheckin->id, 'source_id' => $kr->id, 'revision' => null, 'observed_on' => '2026-12-22', 'value' => '0.000000', 'numerator' => null, 'denominator' => null]])
        ->and(json_encode($traced))->not->toContain('Private checklist note');
    $mixed = app(DirectionDashboardData::class)->forOrganization($org, $founder);
    $mixedItem = collect($mixed['direction']['annualKpis'])->firstWhere('id', $indicator->id);
    expect($mixedItem['actual'])->toBeNull()->and($mixedItem['quarterlyActuals']['Q4'])->toBeNull()->and($mixedItem['measurements'])->toHaveCount(2);
    // The exact-period pin validator makes three SELECTs regardless of allocation count.
    $batch = [];
    $original = StrategicContribution::query()->where('organization_id', $org->id)->findOrFail($a->getAttribute('contribution_id'));
    for ($i = 0; $i < 100; $i++) {
        $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Test department '.$i, 'code' => 'TEST'.$i]);
        $rootCopy = $original->replicate();
        $rootCopy->unit_id = $unit->id;
        $rootCopy->save();
        $definitionCopy = $a->replicate();
        $definitionCopy->setAttribute('contribution_id', $rootCopy->id);
        $definitionCopy->save();
        $batch[$rootCopy->id] = $definitionCopy->id;
    }
    $windowValidator = app(ContributionReportingWindows::class);
    DB::enableQueryLog();
    try {
        foreach ([1, 25, 100] as $size) {
            DB::flushQueryLog();
            $windowValidator->assertUsableMany($org->id, array_slice($batch, 0, $size, true), '2026-12-01', '2026-12-20');
            expect(count(DB::getQueryLog()))->toBe(3);
        }
    } finally {
        DB::disableQueryLog();
    }
    $extra = [];
    for ($i = 0; $i < 499; $i++) {
        $extra[] = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Additional '.$i, 'unit' => '%', 'baseline' => '30', 'target' => '65', 'direction' => 'increase', 'cadence' => 'monthly'])->id;
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $reader->series($org->id, [$indicator->id], '2026-01-01', '2026-12-31');
    $singleQueries = count(DB::getQueryLog());
    DB::flushQueryLog();
    $reader->series($org->id, array_merge([$indicator->id], array_slice($extra, 0, 24)), '2026-01-01', '2026-12-31');
    expect(count(DB::getQueryLog()))->toBe($singleQueries);
    DB::flushQueryLog();
    $reader->series($org->id, array_merge([$indicator->id], $extra), '2026-01-01', '2026-12-31');
    expect(count(DB::getQueryLog()))->toBe($singleQueries)->and($singleQueries)->toBeLessThanOrEqual(6);
    DB::disableQueryLog();
    expect(DB::table('measurements')->where('organization_id', $org->id)->count())->toBe(1);
});
