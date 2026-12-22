<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\People\Models\Employee;
use Modules\People\Models\LeaveRequest;
use Modules\People\Models\LeaveType;

it('lets an employee with the existing approval-request permission request their own leave only', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $volunteer = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Leave QA', 'leave-qa');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $add = function (User $user, string $role) use ($org, $actor): Membership {
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $r = Role::query()->where('organization_id', $org->id)->where('code', $role)->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $r->id]);

        return $member;
    };
    $member = $add($staff, 'member');
    $volunteerSeat = $add($volunteer, 'volunteer');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'QA', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $make = function (Membership $seat, string $ref) use ($org, $location): Employee {
        return Employee::create(['organization_id' => $org->id, 'member_id' => $seat->id, 'staff_no' => $ref, 'legal_name' => 'Test '.$ref, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    };
    $mine = $make($member, 'QA-001');
    $other = $make($actor, 'QA-002');
    $volunteerEmployee = $make($volunteerSeat, 'QA-003');
    $type = LeaveType::create(['organization_id' => $org->id, 'name' => 'Annual', 'paid' => true]);
    $url = "/work/{$org->slug}/people/leave";
    $data = ['employee_id' => $mine->id, 'leave_type_id' => $type->id, 'starts' => '2026-03-01', 'ends' => '2026-03-02', 'days' => '2', 'reason' => 'Synthetic handover'];

    $this->actingAs($staff)->post($url, $data)->assertRedirect();
    $leave = LeaveRequest::query()->where('organization_id', $org->id)->sole();
    expect($leave->employee_id)->toBe($mine->id)->and($leave->reason)->toBe('Synthetic handover');
    $approvalCount = ApprovalRequest::query()->where('organization_id', $org->id)->count();
    $this->actingAs($staff)->post($url, $data)->assertSessionHasErrors('starts');
    $this->actingAs($staff)->post($url, array_replace($data, ['starts' => '2026-03-05', 'ends' => '2026-03-06', 'days' => '3']))->assertSessionHasErrors('days');
    $this->actingAs($staff)->post($url, array_replace($data, ['starts' => '2026-03-09', 'ends' => '2026-03-09', 'days' => '0.0000001']))->assertSessionHasErrors('days');
    expect(ApprovalRequest::query()->where('organization_id', $org->id)->count())->toBe($approvalCount);
    $this->actingAs($staff)->post($url, array_replace($data, ['employee_id' => $other->id]))->assertForbidden();
    $this->actingAs($volunteer)->post($url, array_replace($data, ['employee_id' => $volunteerEmployee->id]))->assertForbidden();
    $mine->update(['left_on' => '2026-02-28']);
    $this->actingAs($staff)->post($url, $data)->assertForbidden();
    $this->actingAs($owner)->post($url, array_replace($data, ['employee_id' => $other->id]))->assertRedirect();
    expect(LeaveRequest::query()->where('organization_id', $org->id)->count())->toBe(2);
});
