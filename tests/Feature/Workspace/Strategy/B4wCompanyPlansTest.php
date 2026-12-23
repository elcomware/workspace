<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyEvidence;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\IndicatorMetricGuard;
use Modules\Strategy\Services\IndicatorSourcePolicies;

it('pins explicit company anchor scope, global weights and one domain and function per metric', function () {
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Company', 'b4w-company', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Strategy', 'starts' => '2027-01-01', 'ends' => '2028-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
    $anchors = [];
    foreach (['DIR', 'OPS', 'SUP'] as $code) {
        $unit = Unit::create(['organization_id' => $org->id, 'name' => $code, 'code' => $code]);
        $anchors[] = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2027, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
    }
    $rules = [];
    $metrics = [];
    foreach (['people', 'process', 'purpose'] as $index => $pillar) {
        $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchors[$index === 2 ? 1 : 0]->id, 'pillar' => $pillar, 'title' => ucfirst($pillar), 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2027-12-31', 'level' => 'company']);
        $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => ucfirst($pillar).' KPI', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
        $metrics[] = $metric;
        $rules[$pillar] = [['key' => $pillar.'-01', 'label' => ['en' => ucfirst($pillar), 'fr' => 'Élément'], 'weight' => 1000000, 'leaves' => [['indicator' => $metric->id, 'weight' => 1000000, 'domain' => $index === 2 ? 'operations' : 'strategic', 'function' => 'management']]]];
    }
    $service = app(B4wCompanyPlans::class);
    expect(fn () => $service->record($org, $member, $plan->id, 2027, null, $rules))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->record($org, $owner, $plan->id, 2026, null, $rules))->toThrow(ValidationException::class);
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign company', 'b4w-company-foreign', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => $service->record($foreign, $foreignOwner, $plan->id, 2027, null, $rules))->toThrow(ModelNotFoundException::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $id = $service->record($org, $owner, $plan->id, 2027, null, $rules);
    $smallQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $version = B4wCompanyVersion::query()->findOrFail($id);
    expect($version->available_anchors)->toBe(array_column(array_map(fn ($a) => ['id' => $a->id], $anchors), 'id'))
        ->and($version->configuration['purpose'][0]['leaves'][0]['annual_plan_id'])->toBe($anchors[1]->id)
        ->and(DB::table('b4w_company_anchors')->where('version_id', $id)->count())->toBe(2)
        ->and(DB::table('b4w_company_metrics')->where('version_id', $id)->count())->toBe(3);
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, null, $rules))->toThrow(ValidationException::class)
        ->and(fn () => $version->update(['revision' => 9]))->toThrow(LogicException::class);
    $wrong = $rules;
    $wrong['people'][0]['leaves'][0]['indicator'] = $metrics[1]->id;
    $wrong['process'][0]['leaves'][0]['indicator'] = $metrics[0]->id;
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $id, $wrong))->toThrow(ValidationException::class);
    expect(fn () => app(IndicatorMetricGuard::class)->ensureUnchanged($metrics[0], [], true))->toThrow(ValidationException::class);
    $metrics[1]->update(['parent_indicator_id' => $metrics[0]->id]);
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $id, $rules))->toThrow(ValidationException::class);
    $metrics[1]->update(['parent_indicator_id' => $metrics[1]->id]);
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $id, $rules))->toThrow(ValidationException::class);
    $metrics[1]->update(['parent_indicator_id' => 99999999]);
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $id, $rules))->toThrow(ValidationException::class);
    $metrics[1]->update(['parent_indicator_id' => null]);
    $id2 = $service->record($org, $owner, $plan->id, 2027, $id, $rules);
    expect(B4wCompanyVersion::query()->findOrFail($id2)->revision)->toBe(2);
    $wide = $rules;
    $wide['people'][0]['leaves'][0]['weight'] = 730000;
    foreach (range(1, 27) as $index) {
        $metric = $metrics[0]->replicate();
        $metric->name = 'Additional metric '.$index;
        $metric->save();
        $wide['people'][0]['leaves'][] = ['indicator' => $metric->id, 'weight' => 10000, 'domain' => 'business', 'function' => 'operations'];
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $id3 = $service->record($org, $owner, $plan->id, 2027, $id2, $wide);
    $wideQueries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($wideQueries)->toBe($smallQueries)->and(DB::table('b4w_company_metrics')->where('version_id', $id3)->count())->toBe(30);

    $this->travelTo(now()->setDate(2027, 12, 22));
    $reader = app(B4wCompanyEvidence::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $initial = $reader->capture($org, $owner, $id);
    $smallRead = count(DB::getQueryLog());
    DB::flushQueryLog();
    $wideRead = $reader->capture($org, $owner, $id3);
    $largeRead = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($largeRead)->toBe($smallRead)->and($wideRead['coverage']['configured_indicators'])->toBe(30);
    expect($initial['score']['score'])->toBeNull()->and($initial['anchor_coverage']['complete'])->toBeFalse();
    foreach (['100', '100', '12.5'] as $i => $value) {
        Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metrics[$i]->id, 'period_end' => '2027-12-21', 'actual' => $value, 'note' => 'Private source narrative', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
    }
    $captured = $reader->capture($org, $owner, $id);
    expect($captured['score']['score'])->toBe('50.00')
        ->and($captured['anchor_coverage']['selected'])->toHaveCount(2)
        ->and($captured['anchor_coverage']['available'])->toHaveCount(3)
        ->and($captured['anchor_coverage']['complete'])->toBeFalse()
        ->and($captured['basis'][$metrics[0]->id]['observations'][0]['value'])->toBe('100.000000')
        ->and(json_encode($captured))->not->toContain('Private source narrative');
    expect(fn () => $reader->capture($org, $member, $id))->toThrow(AuthorizationException::class)
        ->and(fn () => $reader->capture($foreign, $foreignOwner, $id))->toThrow(ModelNotFoundException::class);
    $metrics[1]->update(['parent_indicator_id' => $metrics[0]->id]);
    expect($reader->capture($org, $owner, $id)['score']['score'])->toBeNull();
    $metrics[1]->update(['parent_indicator_id' => null]);
    $kr = KeyResult::create(['organization_id' => $org->id, 'objective_id' => $metrics[0]->objective_id, 'title' => 'Shared cumulative result', 'unit' => '%', 'metric_type' => 'percent', 'target' => 100, 'current_value' => 1, 'direction' => 'increase']);
    $duplicates = [];
    foreach ([['2027-01-01', '2027-06-30', '50'], ['2027-07-01', '2027-12-21', '70']] as $i => [$first, $last, $value]) {
        $duplicate = $metrics[0]->replicate();
        $duplicate->name = 'Cumulative result '.($i + 1);
        $duplicate->save();
        app(IndicatorSourcePolicies::class)->configure($org, $owner, $duplicate->id, [
            'period_start' => $first, 'period_end' => $last, 'source' => 'key_result', 'reducer' => 'latest', 'key_result_id' => $kr->id, 'reason' => 'Configured measurement',
        ]);
        KeyResultCheckin::create(['organization_id' => $org->id, 'key_result_id' => $kr->id, 'recorded_by' => $owner->id, 'observed_on' => $last, 'value' => $value]);
        $duplicates[] = $duplicate;
    }
    $double = $rules;
    $double['people'][0]['leaves'] = array_map(fn ($metric) => ['indicator' => $metric->id, 'weight' => 500000, 'domain' => 'strategic', 'function' => 'management'], $duplicates);
    $doubleId = $service->record($org, $owner, $plan->id, 2027, $id3, $double);
    $duplicateEvidence = $reader->capture($org, $owner, $doubleId);
    expect($duplicateEvidence['score']['score'])->toBeNull()
        ->and($duplicateEvidence['basis'][$duplicates[0]->id]['state'])->toBe('duplicate_provenance')
        ->and($duplicateEvidence['basis'][$duplicates[1]->id]['state'])->toBe('duplicate_provenance')
        ->and($duplicateEvidence['basis'][$duplicates[0]->id]['observations'][0]['id'])->not->toBe($duplicateEvidence['basis'][$duplicates[1]->id]['observations'][0]['id'])
        ->and($duplicateEvidence['basis'][$duplicates[0]->id]['observations'][0]['source_id'])->toBe($kr->id);
    $supportObjective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchors[2]->id, 'pillar' => 'purpose', 'title' => 'Support outcomes', 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2027-12-31', 'level' => 'company']);
    $support = Indicator::create(['organization_id' => $org->id, 'objective_id' => $supportObjective->id, 'name' => 'Support outcome', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
    Measurement::create(['organization_id' => $org->id, 'indicator_id' => $support->id, 'period_end' => '2027-12-21', 'actual' => '12.5', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
    $full = $rules;
    $full['purpose'][0]['leaves'][0]['weight'] = 500000;
    $full['purpose'][0]['leaves'][] = ['indicator' => $support->id, 'weight' => 500000, 'domain' => 'business', 'function' => 'governance'];
    $fullId = $service->record($org, $owner, $plan->id, 2027, $doubleId, $full);
    expect($reader->capture($org, $owner, $fullId)['anchor_coverage']['complete'])->toBeTrue();
    $addedUnit = Unit::create(['organization_id' => $org->id, 'name' => 'Additional', 'code' => 'ADD']);
    AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2027, 'unit_id' => $addedUnit->id, 'owner_id' => $owner->id]);
    $drifted = $reader->capture($org, $owner, $fullId);
    expect($drifted['score']['score'])->toBe('50.00')
        ->and($drifted['anchor_coverage']['complete'])->toBeFalse()
        ->and($drifted['anchor_coverage']['recorded_available'])->toHaveCount(3)
        ->and($drifted['anchor_coverage']['available'])->toHaveCount(4);
    $metrics[1]->objective()->update(['archived_at' => now()]);
    $unknown = $reader->capture($org, $owner, $id);
    expect($unknown['score']['score'])->toBeNull()->and($unknown['basis'][$metrics[1]->id]['actual'])->toBeNull();
    $this->travelBack();
    expect(fn () => DB::transaction(fn () => DB::table('b4w_company_metrics')->where('version_id', $id2)->where('indicator_id', $metrics[0]->id)->update(['annual_plan_id' => $anchors[1]->id])))->toThrow(QueryException::class);
});
