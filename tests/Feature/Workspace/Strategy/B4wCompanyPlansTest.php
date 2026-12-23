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
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\IndicatorMetricGuard;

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

    expect(fn () => DB::transaction(fn () => DB::table('b4w_company_metrics')->where('version_id', $id2)->where('indicator_id', $metrics[0]->id)->update(['annual_plan_id' => $anchors[1]->id])))->toThrow(QueryException::class);
});
