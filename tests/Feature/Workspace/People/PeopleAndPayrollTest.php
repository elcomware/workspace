<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\Payroll\Actions\CreatePayComponent;
use Modules\Payroll\Actions\PreparePayRun;
use Modules\Payroll\Models\PayRule;
use Modules\Payroll\Models\Payslip;
use Modules\People\Actions\CreatePosition;
use Modules\People\Actions\HireAcceptedOffer;
use Modules\People\Actions\HiringDesk;
use Modules\People\Actions\IssueJobOffer;
use Modules\People\Actions\OpenVacancy;
use Modules\People\Actions\RecordInterviewScore;
use Modules\People\Actions\RequestLeave;
use Modules\People\Actions\SubmitApplication;
use Modules\People\Actions\UpdateEmployeeManager;
use Modules\People\Models\Criterion;
use Modules\People\Models\Employee;
use Modules\People\Models\Interview;
use Modules\People\Models\LeaveType;

it('installs all 22 people and payroll tables', function () {
    $tables = [
        'positions', 'vacancies', 'hiring_stages', 'candidates', 'applications',
        'interviews', 'criteria', 'interview_scores', 'job_offers', 'employees',
        'employment_contracts', 'onboarding_plans', 'onboarding_tasks', 'leave_types',
        'leave_balances', 'leave_requests', 'pay_components', 'pay_rules',
        'employee_benefits', 'pay_runs', 'payslips', 'payslip_lines',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('handles recruitment, panel scoring, idempotent hire, cycle-safe reporting, leave, and payroll math', function () {
    $founder = User::factory()->create();
    $otherUser = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'People Studio', 'people-studio', 'XOF');
    app(BootstrapOrganization::class)->handle($otherUser, 'Other Studio', 'other-ppl', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $location = Location::create([
        'organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC',
    ]);
    $unit = Unit::create([
        'organization_id' => $org->id, 'name' => 'Engineering', 'kind' => 'department', 'code' => 'ENG',
    ]);

    $position = app(CreatePosition::class)->handle($org, $actor, [
        'unit_id' => $unit->id, 'title' => 'Lead Engineer', 'grade' => 'L5',
        'reports_to_id' => null, 'description' => 'Architecture and delivery.',
    ]);
    $vacancy = app(OpenVacancy::class)->handle($org, $actor, [
        'position_id' => $position->id, 'closes_at' => now()->addMonth()->toDateTimeString(), 'status' => 'open',
    ]);
    $stage = $vacancy->stages()->firstOrFail();

    $app1 = app(SubmitApplication::class)->handle($org, $vacancy, [
        'full_name' => 'Amina Demo', 'email' => 'amina@example.org', 'phone' => null,
    ]);

    $criterion = Criterion::create([
        'organization_id' => $org->id, 'stage_id' => $stage->id, 'name' => 'System design',
        'weight' => '50.0000', 'max_score' => '10.000000',
    ]);
    $interview = Interview::create([
        'organization_id' => $org->id, 'application_id' => $app1->id, 'stage_id' => $stage->id,
        'scheduled_at' => now()->addDay(), 'status' => 'scheduled', 'notes' => null,
    ]);
    $score = app(RecordInterviewScore::class)->handle($org, $actor, $interview, $criterion, 8.5, 'Strong');
    expect($score->score)->toBe('8.500000');

    // Out-of-range score rejected
    expect(fn () => app(RecordInterviewScore::class)->handle($org, $actor, $interview, $criterion, 12))
        ->toThrow(ValidationException::class);

    // Issue offer & idempotent hire
    $offer = app(IssueJobOffer::class)->handle($org, $actor, $app1, now()->addDays(14)->toDateString(), 'Welcome!');
    $hire = app(HireAcceptedOffer::class);
    $emp1 = $hire->handle($org, $actor, $offer, [
        'staff_no' => 'EMP-001', 'location_id' => $location->id, 'base_pay' => '500000',
        'currency' => 'XOF', 'hired_on' => '2026-01-01', 'onboarding_owner_id' => $actor->id,
    ]);
    $emp1Retry = $hire->handle($org, $actor, $offer, [
        'staff_no' => 'EMP-001-DUP', 'location_id' => $location->id, 'base_pay' => '999999',
        'currency' => 'XOF', 'hired_on' => '2026-01-01', 'onboarding_owner_id' => $actor->id,
    ]);
    expect($emp1->staff_no)->toBe('EMP-0001');
    expect($emp1Retry->id)->toBe($emp1->id);
    expect($emp1Retry->staff_no)->toBe('EMP-0001');
    expect(Employee::query()->where('organization_id', $org->id)->count())->toBe(1);

    // The hiring desk takes the employee number from the numbering service
    $app2 = app(SubmitApplication::class)->handle($org, $vacancy, [
        'full_name' => 'Kofi Demo', 'email' => 'kofi@example.org', 'phone' => null,
    ]);
    app(IssueJobOffer::class)->handle($org, $actor, $app2, now()->addDays(14)->toDateString(), 'Welcome!');
    $app2->update(['outcome' => 'offer']);
    $converted = app(HiringDesk::class)->convert($org, $actor, $app2->refresh(), null, $actor->id);
    expect($converted->staff_no)->toBe('EMP-0002');

    // Circular reporting line rejected
    $emp2 = Employee::create([
        'organization_id' => $org->id, 'member_id' => null, 'hire_offer_id' => null,
        'staff_no' => 'EMP-002', 'legal_name' => 'Second Staff', 'manager_id' => $emp1->id,
        'location_id' => $location->id, 'hired_on' => '2026-01-01',
    ]);
    expect(fn () => app(UpdateEmployeeManager::class)->handle($org, $actor, $emp1, $emp2->id))
        ->toThrow(ValidationException::class);

    // Leave request creates linked approval
    $leaveType = LeaveType::create(['organization_id' => $org->id, 'name' => 'Annual', 'paid' => true]);
    $leave = app(RequestLeave::class)->handle($org, $actor, [
        'employee_id' => $emp1->id, 'leave_type_id' => $leaveType->id,
        'starts' => '2026-03-01', 'ends' => '2026-03-05', 'days' => '5',
    ]);
    expect($leave->approval_id)->toBeGreaterThan(0);

    // Payroll keeps employer contribution separate from employee deduction & net = gross - deductions
    $empDeduction = app(CreatePayComponent::class)->handle($org, $actor, [
        'code' => 'TAX', 'label' => 'Income Tax', 'category' => 'deduction', 'payer' => 'employee', 'taxable' => false,
    ]);
    $emprContrib = app(CreatePayComponent::class)->handle($org, $actor, [
        'code' => 'SOC_EMPR', 'label' => 'Employer Social', 'category' => 'employer_contribution', 'payer' => 'employer', 'taxable' => false,
    ]);
    PayRule::create([
        'organization_id' => $org->id, 'component_id' => $empDeduction->id, 'jurisdiction' => 'TG',
        'starts' => '2026-01-01', 'ends' => null, 'expression' => ['kind' => 'percent_of_base', 'rate' => 10],
        'approved_by' => $actor->id,
    ]);
    PayRule::create([
        'organization_id' => $org->id, 'component_id' => $emprContrib->id, 'jurisdiction' => 'TG',
        'starts' => '2026-01-01', 'ends' => null, 'expression' => ['kind' => 'percent_of_base', 'rate' => 15],
        'approved_by' => $actor->id,
    ]);

    $run = app(PreparePayRun::class)->handle($org, $actor, [
        'starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF',
    ]);
    $slip = Payslip::query()->where('run_id', $run->id)->firstOrFail();
    expect($run->reference)->toBe('RUN-202601-01');
    expect($slip->reference)->toBe('PAY-202601-0001');
    expect($slip->gross)->toBe('500000.0000');
    expect($slip->deductions)->toBe('50000.0000'); // ONLY employee deduction (10%), NOT employer contribution (15%)
    expect($slip->net)->toBe('450000.0000');

    // Dashboards & cross-org isolation
    $this->actingAs($founder)->get("/work/{$org->slug}/people")->assertOk();
    $this->actingAs($founder)->get("/work/{$org->slug}/payroll")->assertOk();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/people")->assertNotFound();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/payroll")->assertNotFound();
});
