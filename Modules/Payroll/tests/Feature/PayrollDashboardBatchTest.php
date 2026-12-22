<?php

namespace Modules\Payroll\Tests\Feature;

use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\Payroll\Models\EmployeeBenefit;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRule;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\PayCalculator;
use Modules\Payroll\Services\PayrollDashboardData;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Tests\TestCase;

final class PayrollDashboardBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_query_budget_is_independent_of_contract_count(): void
    {
        $this->travelTo(now()->setDate(2026, 6, 10));
        [$org, $owner, $location, $position] = $this->fixture('batch-budget');
        $employee = $this->employee($org, $location, 'budget');
        $foreign = $this->fixture('batch-foreign');
        $this->contract($foreign[0], $this->employee($foreign[0], $foreign[2], 'outside'), $foreign[3], 'XOF');
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
        $employee->update(['member_id' => $member->id]);
        $salary = $this->payComponent($org, 'ALLOW', 'earning', 'employer');
        EmployeeBenefit::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'component_id' => $salary->id, 'amount' => '25.0000', 'currency' => 'XOF', 'starts' => '2026-01-01']);
        PayRule::create(['organization_id' => $org->id, 'component_id' => $salary->id, 'jurisdiction' => 'TG', 'starts' => '2026-01-01', 'expression' => ['kind' => 'fixed', 'amount' => 10], 'approved_by' => $owner->id]);
        $dashboard = app(PayrollDashboardData::class);
        $previous = 0;
        $budgets = [];
        foreach ([3, 23, 103] as $count) {
            for ($i = $previous; $i < $count; $i++) {
                $this->contract($org, $employee, $position, 'XOF');
            }
            $previous = $count;
            $dashboard->forOrganization($org, $owner);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $data = $dashboard->forOrganization($org, $owner);
            $budgets[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount($count, $data['contracts']);
            foreach ($data['contracts'] as $row) {
                $this->assertSame(1035.0, $row['preview']['net']);
            }
        }
        fwrite(STDERR, 'Dashboard query counts 3/23/103: '.implode('/', $budgets).PHP_EOL);
        $this->assertLessThanOrEqual(30, max($budgets));
        $this->assertLessThanOrEqual(2, max($budgets) - min($budgets));
        $private = $dashboard->forOrganization($org, $member);
        $this->assertSame([], $private['contracts']);
        $this->assertSame(0, PayComponent::query()->where('organization_id', $org->id)->where('code', 'BASE')->count());
        $this->assertSame(0, PayRun::query()->count());
        $this->assertSame(0, Payslip::query()->count());
    }

    public function test_batched_calculation_preserves_currency_date_and_component_semantics(): void
    {
        [$org, $owner, $location, $position] = $this->fixture('batch-equality');
        $employee = $this->employee($org, $location, 'mixed');
        $another = $this->employee($org, $location, 'decoy');
        $xof = $this->contract($org, $employee, $position, 'XOF');
        $usd = $this->contract($org, $employee, $position, 'USD');
        $earning = $this->payComponent($org, 'ALLOW', 'earning', 'employer');
        $deduction = $this->payComponent($org, 'DEDUCT', 'deduction', 'employee');
        $employer = $this->payComponent($org, 'EMPLOYER', 'employer_contribution', 'employer');
        foreach ([
            [$employee->id, 'XOF', '25.0000', '2026-06-29', null],
            [$employee->id, 'USD', '10.0000', '2026-05-01', '2026-06-01'],
            [$employee->id, 'XOF', '999.0000', '2026-07-01', null],
            [$employee->id, 'USD', '999.0000', '2026-01-01', '2026-05-31'],
            [$another->id, 'XOF', '999.0000', '2026-01-01', null],
        ] as [$employeeId, $currency, $amount, $start, $end]) {
            EmployeeBenefit::create(['organization_id' => $org->id, 'employee_id' => $employeeId, 'currency' => $currency, 'component_id' => $earning->id, 'amount' => $amount, 'starts' => $start, 'ends' => $end]);
        }
        foreach ([
            [$deduction->id, '2026-01-01', '2026-06-01', ['kind' => 'percent_of_base', 'rate' => 10]],
            [$employer->id, '2026-06-29', null, ['kind' => 'fixed', 'amount' => 20]],
            [$deduction->id, '2026-07-01', null, ['kind' => 'fixed', 'amount' => 999]],
        ] as [$componentId, $start, $end, $expression]) {
            PayRule::create(['organization_id' => $org->id, 'component_id' => $componentId, 'jurisdiction' => 'TG', 'starts' => $start, 'ends' => $end, 'expression' => $expression, 'approved_by' => $owner->id]);
        }
        if (DB::connection()->getDriverName() === 'pgsql') {
            EmployeeBenefit::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'currency' => 'XOF', 'component_id' => $earning->id, 'amount' => '5.0000', 'starts' => '2026-06-30']);
        }
        $terms = app(EmploymentTerms::class)->forOrganization($org->id);
        $calculator = app(PayCalculator::class);
        $official = [];
        foreach ($terms as $term) {
            $official[$term->contractId] = $calculator->calculate($org->id, $term, '2026-06-01', '2026-06-30');
        }
        $batch = $calculator->dashboardPreviews($org->id, $terms, '2026-06-01', '2026-06-30');
        $this->assertSame($official, $batch);
        $boundary = DB::connection()->getDriverName() === 'pgsql' ? 5.0 : 0.0;
        $this->assertSame(925.0 + $boundary, $batch[$xof->id]['net']);
        $this->assertSame(910.0, $batch[$usd->id]['net']);
        $this->assertSame(100.0, $batch[$xof->id]['deductions']);
        $this->assertSame(20.0, $batch[$xof->id]['contributions']);
        $this->assertSame(1045.0 + $boundary, $batch[$xof->id]['cost']);
        $this->assertSame([], $calculator->dashboardPreviews($org->id, [], '2026-06-01', '2026-06-30'));
    }

    public function test_opening_payroll_does_not_create_base_but_saving_a_draft_voucher_does(): void
    {
        $this->travelTo(now()->setDate(2026, 6, 10));
        [$org, $owner, $location, $position] = $this->fixture('read-only-base');
        $contract = $this->contract($org, $this->employee($org, $location, 'base'), $position, 'XOF');
        $url = '/work/'.$org->slug.'/payroll';
        $this->actingAs(User::findOrFail($owner->user_id));
        for ($i = 0; $i < 2; $i++) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('contracts.0.preview.net', 1000));
            $this->assertDatabaseMissing('pay_components', ['organization_id' => $org->id, 'code' => 'BASE']);
        }
        $this->assertDatabaseCount('pay_runs', 0);
        $this->assertDatabaseCount('payslips', 0);
        $this->post($url.'/vouchers', ['contract' => $contract->id, 'period' => '2026-06', 'bonus' => 0, 'submit' => false])->assertSessionHasNoErrors()->assertRedirect();
        $base = PayComponent::query()->where('organization_id', $org->id)->where('code', 'BASE')->sole();
        $payslip = Payslip::query()->where('organization_id', $org->id)->where('contract_id', $contract->id)->sole();
        $this->assertSame('1000.0000', $payslip->net);
        $this->assertSame('1000.0000', $payslip->lines()->where('component_id', $base->id)->sole()->amount);
        $this->get($url)->assertOk();
        $this->assertSame($base->id, PayComponent::query()->where('organization_id', $org->id)->where('code', 'BASE')->sole()->id);
    }

    public function test_existing_custom_base_component_is_preserved_in_the_preview(): void
    {
        [$org, , $location, $position] = $this->fixture('existing-base');
        $contract = $this->contract($org, $this->employee($org, $location, 'existing'), $position, 'XOF');
        $base = $this->payComponent($org, 'BASE', 'deduction', 'employee');
        $terms = app(EmploymentTerms::class)->forOrganization($org->id);
        $calculator = app(PayCalculator::class);
        $batch = $calculator->dashboardPreviews($org->id, $terms, '2026-06-01', '2026-06-30');
        $this->assertSame($base->id, $batch[$contract->id]['lines'][0]['component_id']);
        $this->assertSame($calculator->calculate($org->id, $terms[0], '2026-06-01', '2026-06-30'), $batch[$contract->id]);
        $this->assertSame('deduction', $base->fresh()->category);
        $this->assertDatabaseCount('pay_runs', 0);
        $this->assertDatabaseCount('payslips', 0);
    }

    /** @return array{Organization, Membership, Location, Position} */
    private function fixture(string $key): array
    {
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Preview QA', $key, 'XOF');
        $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $location = Location::create(['organization_id' => $org->id, 'name' => 'Office', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
        $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'kind' => 'department', 'code' => 'OPS']);
        $position = Position::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'title' => 'Analyst', 'grade' => 'A', 'description' => '']);

        return [$org, $owner, $location, $position];
    }

    private function employee(Organization $org, Location $location, string $code): Employee
    {
        return Employee::create(['organization_id' => $org->id, 'staff_no' => $code, 'legal_name' => $code, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    }

    private function contract(Organization $org, Employee $employee, Position $position, string $currency): EmploymentContract
    {
        return EmploymentContract::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'position_id' => $position->id, 'category' => 'permanent', 'starts' => '2026-01-01', 'base_pay' => '1000.0000', 'frequency' => 'monthly', 'currency' => $currency]);
    }

    private function payComponent(Organization $org, string $code, string $category, string $payer): PayComponent
    {
        return PayComponent::create(['organization_id' => $org->id, 'code' => $code, 'label' => $code, 'category' => $category, 'payer' => $payer, 'taxable' => true]);
    }
}
