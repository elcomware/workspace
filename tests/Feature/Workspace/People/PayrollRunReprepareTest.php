<?php

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Payroll\Actions\PreparePayRun;
use Modules\Payroll\Actions\ProcessVoucher;
use Modules\Payroll\Models\Payslip;
use Modules\People\Actions\CreatePosition;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @return array{Organization, Membership, Membership, Payslip} */
function payrollRunReprepareFixture(): array
{
    $founder = User::factory()->create();
    $reviewer = User::factory()->create();
    $organisation = app(BootstrapOrganization::class)->handle($founder, 'Voucher QA Studio', 'voucher-qa-studio', 'XOF');
    $preparer = Membership::query()->where('organization_id', $organisation->id)->where('user_id', $founder->id)->firstOrFail();
    $finance = Membership::create(['organization_id' => $organisation->id, 'user_id' => $reviewer->id, 'status' => 'active']);
    $role = Role::query()->where('organization_id', $organisation->id)->where('code', 'finance_officer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($organisation, $preparer, ['member_id' => $finance->id, 'role_id' => $role->id]);
    $location = Location::create(['organization_id' => $organisation->id, 'name' => 'Voucher QA', 'city' => 'Test', 'country' => 'TG', 'timezone' => 'UTC']);
    $unit = Unit::create(['organization_id' => $organisation->id, 'name' => 'Voucher QA', 'kind' => 'department', 'code' => 'QAV']);
    $position = app(CreatePosition::class)->handle($organisation, $preparer, ['unit_id' => $unit->id, 'title' => 'QA role', 'grade' => 'QA', 'reports_to_id' => null, 'description' => 'Synthetic']);
    $employee = Employee::create(['organization_id' => $organisation->id, 'member_id' => $preparer->id, 'staff_no' => 'QAV-01', 'legal_name' => 'Voucher QA Employee', 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $contract = EmploymentContract::create(['organization_id' => $organisation->id, 'employee_id' => $employee->id, 'position_id' => $position->id, 'category' => 'permanent', 'starts' => '2026-01-01', 'base_pay' => '1000', 'frequency' => 'monthly', 'currency' => 'XOF']);
    $payslip = app(ProcessVoucher::class)->prepare($organisation, $preparer, $contract->id, '2026-01', 42, 'QA draft', false);

    return [$organisation, $preparer, $finance, $payslip];
}

it('reprepares drafts but preserves submitted approved and paid voucher details and lines', function (): void {
    [$organisation, $preparer, $finance, $draft] = payrollRunReprepareFixture();
    $vouchers = app(ProcessVoucher::class);
    $runs = app(PreparePayRun::class);
    $period = ['starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF'];
    $runs->handle($organisation, $preparer, $period);
    expect($draft->refresh()->bonus)->toBe('0.0000')->and($draft->status)->toBe('draft');

    $submitted = $vouchers->prepare($organisation, $preparer, $draft->contract_id, '2026-01', 777, 'QA protected submission', true);
    $lineIds = $submitted->lines()->orderBy('id')->pluck('id')->all();
    $gross = $submitted->gross;
    foreach (['submitted', 'approved', 'paid'] as $status) {
        if ($status === 'approved') {
            $vouchers->decide($organisation, $finance, $submitted, true, 'QA independent approval');
        }
        if ($status === 'paid') {
            $vouchers->pay($organisation, $finance, $submitted, '2026-01-31', 'QA payment record only');
        }
        $runs->handle($organisation, $preparer, $period);
        $submitted->refresh();
        expect($submitted->status)->toBe($status)
            ->and($submitted->gross)->toBe($gross)
            ->and($submitted->bonus)->toBe('777.0000')
            ->and($submitted->notes)->toBe('QA protected submission')
            ->and($submitted->lines()->orderBy('id')->pluck('id')->all())->toBe($lineIds);
    }
    expect($submitted->payment_reference)->toBe('QA payment record only')
        ->and(array_column($submitted->trail ?? [], 'status'))->toBe(['draft', 'submitted', 'approved', 'paid']);
});

it('rejects stale payroll preparer permission without touching vouchers or run audit', function (): void {
    [$organisation, $preparer, , $draft] = payrollRunReprepareFixture();
    Membership::query()->whereKey($preparer->id)->update(['status' => 'inactive']);
    $period = ['starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF'];
    expect(fn () => app(PreparePayRun::class)->handle($organisation, $preparer, $period))->toThrow(HttpException::class);
    expect(fn () => app(ProcessVoucher::class)->prepare($organisation, $preparer, $draft->contract_id, '2026-01', 999, 'QA rejected', true))->toThrow(HttpException::class);
    expect($draft->refresh()->status)->toBe('draft')
        ->and($draft->bonus)->toBe('42.0000')
        ->and(array_column($draft->trail ?? [], 'status'))->toBe(['draft'])
        ->and(DB::table('audit_events')->where('organization_id', $organisation->id)->where('action', 'payroll.run.prepared')->count())->toBe(0);
});

it('keeps the draft figures and original lines if their batch audit write fails', function (): void {
    [$organisation, $preparer, , $draft] = payrollRunReprepareFixture();
    $original = $draft->lines()->orderBy('id')->pluck('id')->all();
    $this->mock(AuditTrail::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('QA batch audit failure')));
    $period = ['starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF'];

    expect(fn () => app(PreparePayRun::class)->handle($organisation, $preparer, $period))->toThrow(RuntimeException::class, 'QA batch audit failure');
    expect($draft->refresh()->bonus)->toBe('42.0000')
        ->and($draft->lines()->orderBy('id')->pluck('id')->all())->toBe($original)
        ->and(array_column($draft->trail ?? [], 'status'))->toBe(['draft']);
});
