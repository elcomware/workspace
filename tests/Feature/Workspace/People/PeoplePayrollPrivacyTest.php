<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Payroll\Actions\PreparePayRun;
use Modules\Payroll\Models\Payslip;
use Modules\People\Actions\CreatePosition;
use Modules\People\Actions\RequestLeave;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\LeaveBalance;
use Modules\People\Models\LeaveType;

it('returns only authorised private employee and payroll records in the actual page payloads', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $volunteer = User::factory()->create();
    $finance = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Privacy Studio', 'privacy-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $add = function (User $user, string $role) use ($org, $actor): Membership {
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $r = Role::query()->where('organization_id', $org->id)->where('code', $role)->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $r->id]);

        return $member;
    };
    $seat = $add($staff, 'member');
    $add($volunteer, 'volunteer');
    $add($finance, 'finance_officer');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'QA', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'QA', 'kind' => 'department', 'code' => 'QA']);
    $position = app(CreatePosition::class)->handle($org, $actor, ['unit_id' => $unit->id, 'title' => 'Test role', 'grade' => 'QA', 'reports_to_id' => null, 'description' => 'Synthetic fixture']);
    $leaveType = LeaveType::create(['organization_id' => $org->id, 'name' => 'Annual', 'paid' => true]);
    $make = function (Membership $member, string $ref, string $base) use ($org, $actor, $location, $position, $leaveType): array {
        $employee = Employee::create(['organization_id' => $org->id, 'member_id' => $member->id, 'staff_no' => $ref, 'legal_name' => 'Fixture '.$ref, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
        $contract = EmploymentContract::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'position_id' => $position->id, 'category' => 'permanent', 'starts' => '2026-01-01', 'base_pay' => $base, 'frequency' => 'monthly', 'currency' => 'XOF']);
        $leave = app(RequestLeave::class)->handle($org, $actor, ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'starts' => '2026-02-01', 'ends' => '2026-02-02', 'days' => '2']);
        $leave->update(['reason' => 'Private fixture '.$ref]);
        LeaveBalance::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => 2026, 'granted' => '20', 'carried' => '0']);

        return [$employee, $contract];
    };
    [$mine, $mineContract] = $make($seat, 'QA-001', '100000');
    [$other, $otherContract] = $make($actor, 'QA-002', '200000');
    $run = app(PreparePayRun::class)->handle($org, $actor, ['starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF']);
    $ownSlip = Payslip::query()->where('run_id', $run->id)->where('contract_id', $mineContract->id)->firstOrFail();
    $ownSlip->update(['status' => 'approved', 'notes' => 'Internal review', 'comment' => 'Private reviewer note']);
    Payslip::query()->where('run_id', $run->id)->where('contract_id', $otherContract->id)->firstOrFail()->update(['status' => 'paid']);
    app(PreparePayRun::class)->handle($org, $actor, ['starts' => '2026-02-01', 'ends' => '2026-02-28', 'currency' => 'XOF']);

    $people = "/work/{$org->slug}/people";
    $payroll = "/work/{$org->slug}/payroll";
    $this->actingAs($staff)->get($people)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('staff', 2)->has('contracts', 1)->where('contracts.0.employee', $mine->id)
        ->has('leave', 1)->where('leave.0.employee', $mine->id)->has('balances', 1)->where('balances.0.employee', $mine->id));
    $this->actingAs($staff)->get($payroll)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('vouchers', 1)->where('vouchers.0.id', (string) $ownSlip->id)->where('vouchers.0.status', 'Approved')
        ->where('vouchers.0.notes', '')->where('vouchers.0.comment', '')->where('vouchers.0.trail', [])
        ->where('vouchers.0.cost', 0)->where('vouchers.0.createdBy', null)
        ->where('vouchers.0.lines', fn ($lines) => collect($lines)->every(fn ($line) => $line[2] === 'cash'))
        ->has('contracts', 0)->has('runs', 0)->has('components', 0)
        ->where('stats.payslips', 1));
    $this->actingAs($volunteer)->get($people)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('staff', 2)->has('contracts', 0)->has('leave', 0)->has('balances', 0));
    $this->actingAs($volunteer)->get($payroll)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('vouchers', 0)->has('contracts', 0)->has('runs', 0)->where('stats.payslips', 0));
    $this->actingAs($owner)->get($people)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('contracts', 2)->has('leave', 2)->has('balances', 2));
    $this->actingAs($finance)->get($payroll)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('isFinance', true)->has('contracts', 2)->has('runs', 2)->has('vouchers', 4));
});
