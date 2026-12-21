<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\CreateReviewCycle;
use Modules\Performance\Actions\FinalizeAppraisalScore;
use Modules\Performance\Actions\RecordReviewDecision;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\EmployeeGoal;
use Modules\Performance\Models\Evaluation;
use Modules\Performance\Models\GoalScore;
use Modules\Strategy\Actions\CreateObjective;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\KpiCalculator;

it('installs all 18 strategy and performance tables', function () {
    $tables = [
        'strategic_plans', 'annual_plans', 'objectives', 'indicators', 'measurements',
        'stakeholders', 'stakeholder_interests', 'initiatives', 'offer_strategies', 'offer_results',
        'review_cycles', 'rating_bands', 'appraisals', 'employee_goals', 'goal_evidence',
        'evaluations', 'goal_scores', 'review_decisions',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('evaluates KPIs across increase, decrease, maintain, zero baseline, and missing actuals', function () {
    $calc = app(KpiCalculator::class);

    // Increase with outperformance > 100%
    $inc = $calc->evaluate('increase', 10, 20, 25);
    expect($inc['gap'])->toBe(5.0);
    expect($inc['attainment'])->toBe(150.0);
    expect($inc['status'])->toBe('on_track');

    // Decrease (lower is better)
    $dec = $calc->evaluate('decrease', 50, 20, 15);
    expect($dec['gap'])->toBe(5.0);
    expect($dec['status'])->toBe('on_track');

    // Maintain
    $mnt = $calc->evaluate('maintain', 100, 100, 95);
    expect($mnt['gap'])->toBe(-5.0);
    expect($mnt['status'])->toBe('behind');

    // Zero baseline span
    $zero = $calc->evaluate('increase', 10, 10, 12);
    expect($zero['attainment'])->toBeNull();

    // Missing actual
    $missing = $calc->evaluate('increase', 0, 100, null);
    expect($missing['status'])->toBe('missing');
    expect($missing['gap'])->toBeNull();
});

it('enforces weight sums of 100 on appraisals, records score overrides, and blocks cross-org access', function () {
    $founder = User::factory()->create();
    $otherUser = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Strat Studio', 'strat-studio', 'XOF');
    app(BootstrapOrganization::class)->handle($otherUser, 'Other Strat', 'other-strat', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Ops', 'kind' => 'department', 'code' => 'OPS']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $emp = Employee::create([
        'organization_id' => $org->id, 'member_id' => $actor->id, 'hire_offer_id' => null,
        'staff_no' => 'S-01', 'legal_name' => 'Director', 'manager_id' => null,
        'location_id' => $location->id, 'hired_on' => '2026-01-01',
    ]);

    $plan = StrategicPlan::create([
        'organization_id' => $org->id, 'name' => '2026-2028 Plan', 'starts' => '2026-01-01',
        'ends' => '2028-12-31', 'purpose' => 'Impact', 'status' => 'active', 'owner_id' => $actor->id,
    ]);
    $annual = AnnualPlan::create([
        'organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026,
        'unit_id' => $unit->id, 'owner_id' => $actor->id,
    ]);
    $objective = app(CreateObjective::class)->handle($org, $actor, [
        'annual_plan_id' => $annual->id, 'parent_id' => null, 'pillar' => 'purpose',
        'title' => 'Customer outcomes', 'weight' => '100', 'due_on' => '2026-12-31',
    ]);
    $indicator = Indicator::create([
        'organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'NPS',
        'unit' => 'pts', 'baseline' => '40', 'target' => '60', 'direction' => 'increase', 'cadence' => 'quarterly',
    ]);

    $cycle = app(CreateReviewCycle::class)->handle($org, $actor, [
        'name' => '2026 Annual Review', 'annual_plan_id' => $annual->id,
        'starts' => '2026-01-01', 'ends' => '2026-12-31', 'status' => 'open',
    ]);
    $appraisal = Appraisal::create([
        'organization_id' => $org->id, 'cycle_id' => $cycle->id, 'employee_id' => $emp->id,
        'manager_id' => $emp->id, 'status' => 'open',
    ]);
    $goal = EmployeeGoal::create([
        'organization_id' => $org->id, 'appraisal_id' => $appraisal->id, 'indicator_id' => $indicator->id,
        'title' => 'Raise NPS', 'target' => '60', 'weight' => '100',
    ]);

    // Evaluation weights must sum to 100
    $selfEval = Evaluation::create([
        'organization_id' => $org->id, 'appraisal_id' => $appraisal->id, 'reviewer_id' => $emp->id,
        'perspective' => 'self', 'weight' => '40', 'submitted_at' => now(),
    ]);
    GoalScore::create([
        'organization_id' => $org->id, 'evaluation_id' => $selfEval->id, 'goal_id' => $goal->id,
        'score' => '80', 'feedback' => 'Self assessment',
    ]);

    expect(fn () => app(FinalizeAppraisalScore::class)->handle($org, $actor, $appraisal))
        ->toThrow(ValidationException::class);

    $mgrEval = Evaluation::create([
        'organization_id' => $org->id, 'appraisal_id' => $appraisal->id, 'reviewer_id' => $emp->id,
        'perspective' => 'manager', 'weight' => '60', 'submitted_at' => now(),
    ]);
    GoalScore::create([
        'organization_id' => $org->id, 'evaluation_id' => $mgrEval->id, 'goal_id' => $goal->id,
        'score' => '90', 'feedback' => 'Manager assessment',
    ]);

    $scored = app(FinalizeAppraisalScore::class)->handle($org, $actor, $appraisal);
    expect((float) $scored->final_score)->toBe(86.0); // 0.4*80 + 0.6*90
    expect($scored->band?->label)->toBe('Exceeds expectations');

    // Bonus without currency rejected
    expect(fn () => app(RecordReviewDecision::class)->handle($org, $actor, $scored, [
        'new_score' => 92, 'reason' => 'Calibration', 'bonus' => '100000', 'currency' => null,
        'development_plan' => null, 'letter_id' => null,
    ]))->toThrow(ValidationException::class);

    // Valid override preserves previous_score
    $decision = app(RecordReviewDecision::class)->handle($org, $actor, $scored, [
        'new_score' => 92, 'reason' => 'Calibration committee', 'bonus' => '100000', 'currency' => 'XOF',
        'development_plan' => 'Lead strategy workshop', 'letter_id' => null,
    ]);
    expect((float) $decision->previous_score)->toBe(86.0);
    expect((float) $decision->new_score)->toBe(92.0);

    // Dashboards & cross-org isolation
    $this->actingAs($founder)->get("/work/{$org->slug}/strategy")->assertOk();
    $this->actingAs($founder)->get("/work/{$org->slug}/performance")->assertOk();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/strategy")->assertNotFound();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/performance")->assertNotFound();
});
