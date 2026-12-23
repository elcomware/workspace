<?php

namespace Tests\Feature\Workspace\Strategy;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\AuthoritativeIndicatorReadings;
use Modules\Strategy\Services\IndicatorSourcePolicies;
use Tests\TestCase;

final class B4wManualProvenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_manual_window_preserves_numeric_observations_without_private_text(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22));
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'P4 provenance', 'p4-provenance', 'XOF');
        $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR']);
        $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Annual plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
        $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
        $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Observed delivery', 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
        $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Delivery KPI', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly', 'method' => 'Average']);
        foreach ([['2026-12-01', '10'], ['2026-12-02', '20'], ['2026-12-21', '30']] as [$date, $value]) {
            Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metric->id, 'period_end' => $date, 'actual' => $value, 'note' => 'Private manual narrative', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        }
        app(IndicatorSourcePolicies::class)->configure($org, $owner, $metric->id, ['period_start' => '2026-12-01', 'period_end' => '2026-12-09', 'source' => 'manual', 'reducer' => 'average', 'reason' => 'Aggregate the observations']);
        $service = app(AuthoritativeIndicatorReadings::class);
        $legacy = $service->series($org->id, [$metric->id]);
        $traced = $service->series($org->id, [$metric->id], '2026-01-01', '2026-12-31', true)[$metric->id];
        expect($legacy[$metric->id][1]['note'])->toBe('Private manual narrative')
            ->and($traced[0]['actual'])->toBe('15.000000')
            ->and(array_column($traced[0]['observations'], 'value'))->toBe(['10.000000', '20.000000'])
            ->and($traced[1]['observations'][0])->toMatchArray(['kind' => 'manual_measurement', 'revision' => null, 'observed_on' => '2026-12-21', 'value' => '30.000000'])
            ->and(json_encode($traced))->not->toContain('Private manual narrative');
        Measurement::query()->whereKey($traced[1]['observations'][0]['id'])->update(['actual' => '50']);
        expect($traced[1]['observations'][0]['value'])->toBe('30.000000');
        $this->travelBack();
    }
}
