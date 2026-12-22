<?php

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Payroll\Actions\ProcessVoucher;
use Modules\Payroll\Models\Payslip;
use Modules\People\Actions\CreatePosition;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @return array{Organization, Membership, Membership, Payslip} */
function voucherTransitionFixture(): array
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
    $payslip = app(ProcessVoucher::class)->prepare($organisation, $preparer, $contract->id, '2026-01', 0, 'QA submission', true);

    return [$organisation, $preparer, $finance, $payslip];
}

function voucherTransitionAuditCount(Payslip $voucher, string $status): int
{
    return DB::table('audit_events')->where('organization_id', $voucher->organization_id)
        ->where('entity', 'payslip')->where('record_id', $voucher->id)->where('action', 'payroll.voucher.'.$status)->count();
}

it('refuses stale approval and payment snapshots without overwriting the first decision or duplicating payment', function (): void {
    [$organisation, , $finance, $submitted] = voucherTransitionFixture();
    $action = app(ProcessVoucher::class);
    $staleDecision = Payslip::query()->findOrFail($submitted->id);
    $approved = $action->decide($organisation, $finance, $submitted, true, 'QA first decision');
    expect(fn () => $action->decide($organisation, $finance, $staleDecision, false, 'QA stale return'))->toThrow(ValidationException::class);

    $stalePayment = Payslip::query()->findOrFail($approved->id);
    $action->pay($organisation, $finance, $approved, '2026-01-31', 'QA original payment');
    expect(fn () => $action->pay($organisation, $finance, $stalePayment, '2026-02-01', 'QA duplicate payment'))->toThrow(ValidationException::class);

    $record = $approved->refresh();
    expect($record->status)->toBe('paid')
        ->and($record->comment)->toBe('QA first decision')
        ->and($record->payment_reference)->toBe('QA original payment')
        ->and($record->paid_on?->toDateString())->toBe('2026-01-31')
        ->and(array_column($record->trail ?? [], 'status'))->toBe(['submitted', 'approved', 'paid'])
        ->and(voucherTransitionAuditCount($record, 'approved'))->toBe(1)
        ->and(voucherTransitionAuditCount($record, 'returned'))->toBe(0)
        ->and(voucherTransitionAuditCount($record, 'paid'))->toBe(1);
});

it('checks current reviewer permission and the latest preparer and employee before deciding', function (): void {
    [$organisation, $preparer, $finance, $submitted] = voucherTransitionFixture();
    $action = app(ProcessVoucher::class);
    expect(fn () => $action->decide($organisation, $preparer, $submitted, true, 'QA self approval'))->toThrow(ValidationException::class);

    Payslip::query()->whereKey($submitted->id)->update(['prepared_by' => $finance->id]);
    expect(fn () => $action->decide($organisation, $finance, $submitted, true, 'QA changed preparer'))->toThrow(ValidationException::class);
    Payslip::query()->whereKey($submitted->id)->update(['prepared_by' => $preparer->id]);
    Employee::query()->where('organization_id', $organisation->id)->where('member_id', $preparer->id)->update(['member_id' => $finance->id]);
    expect(fn () => $action->decide($organisation, $finance, $submitted, true, 'QA changed employee'))->toThrow(ValidationException::class);
    Employee::query()->where('organization_id', $organisation->id)->where('member_id', $finance->id)->update(['member_id' => $preparer->id]);

    DB::table('role_assignments')->where('organization_id', $organisation->id)->where('member_id', $finance->id)->delete();
    expect(fn () => $action->decide($organisation, $finance, $submitted, true, 'QA revoked reviewer'))->toThrow(HttpException::class);
    expect($submitted->refresh()->status)->toBe('submitted')
        ->and(array_column($submitted->trail ?? [], 'status'))->toBe(['submitted'])
        ->and(voucherTransitionAuditCount($submitted, 'approved'))->toBe(0);
});

it('rolls the status, payment details and trail back if audit insertion fails', function (): void {
    [$organisation, , $finance, $submitted] = voucherTransitionFixture();
    $approved = app(ProcessVoucher::class)->decide($organisation, $finance, $submitted, true, 'QA approved');
    $this->mock(AuditTrail::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('QA audit failure')));

    expect(fn () => app(ProcessVoucher::class)->pay($organisation, $finance, $approved, '2026-01-31', 'QA failed payment'))->toThrow(RuntimeException::class, 'QA audit failure');
    $record = $approved->refresh();
    expect($record->status)->toBe('approved')
        ->and($record->payment_reference)->toBeNull()
        ->and($record->paid_on)->toBeNull()
        ->and(array_column($record->trail ?? [], 'status'))->toBe(['submitted', 'approved'])
        ->and(voucherTransitionAuditCount($record, 'paid'))->toBe(0);
});
