<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\B4wMeasurementPin;
use Modules\Strategy\Services\ReviseB4wAttainmentPolicy;

it('preserves prior frozen pins and attainment policy unless live definitions are explicitly reviewed', function (): void {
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
    $stamp = function (Indicator $metric) use ($org, $plan): string {
        $objective = $metric->objective()->firstOrFail();

        return B4wMeasurementPin::stamp($org->id, $plan->id, 2027, [
            'indicator' => $metric->id, 'label' => $metric->name, 'objective' => $metric->objective_id, 'annual_plan_id' => $objective->annual_plan_id,
            'baseline' => $metric->baseline, 'target' => $metric->target, 'direction' => $metric->direction, 'unit' => $metric->unit, 'method' => $metric->method,
        ]);
    };
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, null, $rules, null, []))->toThrow(ValidationException::class);
    $pins = [];
    foreach ($metrics as $metric) {
        $pins[$metric->id] = $stamp($metric->fresh());
    }
    $base = '/work/b4w-company/strategy/b4w/company/'.$plan->id;
    $this->actingAs($member->user)->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$anchors[0]->id)->assertForbidden();
    $this->actingAs($owner->user)->get($base.'?year=2027&preview=1')->assertInertia(fn (Assert $page) => $page->component('strategy/b4w-company-scorecard')->where('canEditRules', true)->where('years.0', 2027));
    $this->get($base.'/rules?year=2027')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $page) => $page->component('strategy/b4w-company-rules')->where('current', null)->has('anchors', 3)->where('anchors.0.label', 'DIR'));
    $this->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$anchors[0]->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(1, 'items')->assertJsonPath('items.0.indicator', (string) $metrics[0]->id)->assertJsonPath('items.0.pin.stamp', $pins[$metrics[0]->id])->assertJsonMissingPath('items.0.pin.actual');
    $this->getJson($base.'/rules/indicators?year=2027&pillar=process&anchor='.$anchors[1]->id)->assertOk()->assertJsonCount(0, 'items');
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other', 'rules-foreign', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    $foreignPlan = StrategicPlan::create(['organization_id' => $foreign->id, 'name' => 'Other plan', 'starts' => '2027-01-01', 'ends' => '2027-12-31', 'purpose' => 'Other', 'status' => 'active', 'owner_id' => $foreignOwner->id]);
    $foreignUnit = Unit::create(['organization_id' => $foreign->id, 'name' => 'Private', 'code' => 'PRIVATE']);
    $foreignAnchor = AnnualPlan::create(['organization_id' => $foreign->id, 'plan_id' => $foreignPlan->id, 'year' => 2027, 'unit_id' => $foreignUnit->id, 'owner_id' => $foreignOwner->id]);
    $this->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$foreignAnchor->id)->assertNotFound();
    $this->getJson('/work/b4w-company/strategy/b4w/company/'.$foreignPlan->id.'/rules?year=2027')->assertNotFound();
    $duplicateObjective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchors[0]->id, 'pillar' => 'people', 'title' => 'Other objective', 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2027-12-31', 'level' => 'company']);
    $duplicate = Indicator::create(['organization_id' => $org->id, 'objective_id' => $duplicateObjective->id, 'name' => $metrics[0]->name, 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
    $duplicatePage = $this->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$anchors[0]->id)->assertOk()->assertJsonCount(2, 'items');
    $duplicatePage->assertJsonPath('items.0.pin.label', $metrics[0]->name)->assertJsonPath('items.1.pin.label', $metrics[0]->name)->assertJsonPath('items.1.pin.objectiveTitle', 'Other objective')->assertJsonPath('items.1.pin.indicator', (string) $duplicate->id);
    foreach (range(1, 25) as $n) {
        Indicator::create(['organization_id' => $org->id, 'objective_id' => $metrics[0]->objective_id, 'name' => 'Extra '.$n, 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
    }
    $firstPage = $this->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$anchors[0]->id)->assertOk()->assertJsonCount(25, 'items');
    $secondPage = $this->getJson($base.'/rules/indicators?year=2027&pillar=people&anchor='.$anchors[0]->id.'&after='.$firstPage->json('next'))->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('next', null);
    expect(array_intersect(array_column($firstPage->json('items'), 'indicator'), array_column($secondPage->json('items'), 'indicator')))->toBe([]);

    $this->getJson($base.'/rules/indicators?year=2026&pillar=people&anchor='.$anchors[0]->id)->assertUnprocessable();
    $this->post($base.'/rules', ['year' => 2027], ['Accept' => 'application/json'])->assertStatus(406);
    $body = ['year' => 2027, 'previous' => null, 'configuration' => $rules, 'pins' => []];
    $this->postJson($base.'/rules', $body)->assertUnprocessable();
    $body['pins'] = array_map(fn ($id, $stamp) => ['indicator' => (string) $id, 'stamp' => $stamp], array_keys($pins), array_values($pins));
    $this->actingAs($member->user)->postJson($base.'/rules', $body)->assertForbidden();
    $response = $this->actingAs($owner->user)->postJson($base.'/rules', $body)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    $id = (int) $response->json('id');
    $this->postJson($base.'/rules', $body)->assertUnprocessable();
    $this->get($base.'/rules?year=2027')->assertInertia(fn (Assert $page) => $page->where('current.id', (string) $id)->where('rules.people.0.leaves.0.pin.stamp', null));
    $v1 = B4wCompanyVersion::query()->findOrFail($id);
    expect($v1->presentation_policy)->toBeNull();
    $policy = app(ReviseB4wAttainmentPolicy::class)->handle($org, $owner, $plan->id, 2027, $id, ['1', '2', '3', '4'], 'Synthetic policy');
    $metrics[0]->update(['target' => '200', 'name' => 'Changed target']);
    $changed = $rules;
    $changed['people'][0]['leaves'][0]['function'] = 'governance';
    $v3id = $service->record($org, $owner, $plan->id, 2027, $policy, $changed, null, []);
    $v3 = B4wCompanyVersion::query()->findOrFail($v3id);
    expect($v3->configuration['people'][0]['leaves'][0]['target'])->toBe($v1->configuration['people'][0]['leaves'][0]['target'])
        ->and($v3->configuration['people'][0]['leaves'][0]['label'])->toBe($v1->configuration['people'][0]['leaves'][0]['label'])
        ->and($v3->configuration['people'][0]['leaves'][0]['function'])->toBe('governance')
        ->and($v3->presentation_policy['thresholds'])->toBe(['1.0000', '2.0000', '3.0000', '4.0000']);
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $v3id, $changed, null, [$metrics[0]->id => $pins[$metrics[0]->id]]))->toThrow(ValidationException::class);
    $v4id = $service->record($org, $owner, $plan->id, 2027, $v3id, $changed, null, [$metrics[0]->id => $stamp($metrics[0]->fresh())]);
    $v4 = B4wCompanyVersion::query()->findOrFail($v4id);
    expect($v4->configuration['people'][0]['leaves'][0]['target'])->toBe('200.000000')
        ->and($v4->configuration['people'][0]['leaves'][0]['label'])->toBe('Changed target')
        ->and($v4->presentation_policy)->toBe($v3->presentation_policy)
        ->and($v1->fresh()->configuration['people'][0]['leaves'][0]['target'])->not->toBe('200.000000');
    expect(fn () => $service->record($org, $owner, $plan->id, 2027, $v3id, $changed, null, []))->toThrow(ValidationException::class);
});
