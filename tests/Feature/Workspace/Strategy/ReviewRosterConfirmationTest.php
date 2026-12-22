<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Services\ConfirmedReviewRoster;

it('confirms a complete current roster once, records explicit overrides and rejects stale or ineligible assignments', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Confirm', 'confirm', 'XOF');
    $managerMembership = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $makeMember = fn ($status = 'active') => Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => $status]);
    $peerMembership = $makeMember();
    $suspendedMembership = $makeMember('suspended');
    $ordinary = $makeMember();
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $employee = fn ($name, $member = null, $manager = null) => Employee::create([
        'organization_id' => $org->id, 'staff_no' => $name, 'legal_name' => $name, 'member_id' => $member?->id,
        'manager_id' => $manager?->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01',
    ]);
    $manager = $employee('Manager', $managerMembership);
    $peer = $employee('Peer', $peerMembership);
    $suspended = $employee('Suspended', $suspendedMembership);
    $cleaner = $employee('Cleaner', null, $manager);
    $url = "/work/{$org->slug}/performance/review-roster";
    $scope = ['date' => '2026-12-22', 'scope' => 'individual', 'subject_id' => $cleaner->id];
    $preview = $this->actingAs($founder)->getJson($url.'?'.http_build_query($scope))->assertOk()->json();
    expect($preview['fingerprint'])->toHaveLength(64);
    $assignment = ['employee_id' => $cleaner->id, 'manager_id' => $peer->id, 'peer_id' => $manager->id, 'reason' => 'The recorded manager will review as peer.'];
    $request = $scope + ['fingerprint' => $preview['fingerprint'], 'assignments' => [$assignment]];
    $this->postJson($url, $request)->assertCreated();
    $id = DB::table('review_roster_proposals')->where('organization_id', $org->id)->value('id');
    expect($id)->not->toBeNull();
    $this->assertDatabaseHas('review_roster_proposal_entries', [
        'organization_id' => $org->id, 'proposal_id' => $id, 'employee_id' => $cleaner->id,
        'suggested_manager_id' => $manager->id, 'manager_id' => $peer->id, 'peer_id' => $manager->id,
        'override_reason' => $assignment['reason'],
    ]);
    $this->postJson($url, $request)->assertOk();
    $this->getJson($url.'?'.http_build_query($scope))->assertOk()
        ->assertJsonPath('confirmed.id', $id)
        ->assertJsonPath('confirmed.assignments.0.employee_id', $cleaner->id)
        ->assertJsonPath('confirmed.assignments.0.manager_id', $peer->id)
        ->assertJsonPath('confirmed.assignments.0.reason', $assignment['reason']);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $reopened = app(ConfirmedReviewRoster::class)->latest($org->id, $managerMembership->id, $preview['fingerprint']);
        expect($reopened['id'])->toBe($id)->and(count(DB::getQueryLog()))->toBe(1);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect(DB::table('review_roster_proposals')->where('organization_id', $org->id)->count())->toBe(1)
        ->and(DB::table('review_roster_proposal_entries')->where('proposal_id', $id)->count())->toBe(1)
        ->and(DB::table('audit_events')->where('organization_id', $org->id)->where('record_id', $id)->where('action', 'performance.roster_confirmed')->count())->toBe(1);
    foreach ([
        array_replace($assignment, ['reason' => '']),
        array_replace($assignment, ['manager_id' => $suspended->id]),
        array_replace($assignment, ['peer_id' => $peer->id]),
        array_replace($assignment, ['peer_id' => $cleaner->id]),
    ] as $invalid) {
        $this->postJson($url, array_replace($request, ['assignments' => [$invalid]]))->assertUnprocessable();
    }
    $this->postJson($url, array_replace($request, ['assignments' => []]))->assertUnprocessable();
    // Intentional revert is a new revision, not the idempotent retry of the first proposal.
    $change = array_replace($assignment, ['reason' => 'Updated reason for the same reviewers.']);
    $changedRequest = array_replace($request, ['previous_id' => $id, 'assignments' => [$change]]);
    $secondId = $this->postJson($url, $changedRequest)->assertCreated()->json('id');
    $revert = array_replace($request, ['previous_id' => $secondId]);
    $revertedId = $this->postJson($url, $revert)->assertCreated()->json('id');
    expect($revertedId)->not->toBe($id)->and($revertedId)->not->toBe($secondId);
    $this->postJson($url, $revert)->assertOk()->assertJsonPath('id', $revertedId);
    $this->getJson($url.'?'.http_build_query($scope))->assertOk()->assertJsonPath('confirmed.id', $revertedId)->assertJsonPath('confirmed.assignments.0.reason', $assignment['reason']);
    $this->postJson($url, $request)->assertUnprocessable();
    $this->actingAs($ordinary->user)->postJson($url, $request)->assertForbidden();
    $role = DB::table('roles')->insertGetId(['organization_id' => $org->id, 'code' => 'access-only', 'title' => 'Access only']);
    $permission = DB::table('permissions')->where('organization_id', $org->id)->where('code', 'access.manage')->value('id');
    DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $permission]);
    DB::table('role_assignments')->insert(['organization_id' => $org->id, 'member_id' => $ordinary->id, 'role_id' => $role, 'granted_by' => $managerMembership->id, 'starts' => now()]);
    $this->actingAs($ordinary->user)->getJson($url.'?'.http_build_query($scope))->assertOk()->assertJsonPath('confirmed', null);
    $this->postJson($url, $request)->assertCreated();
    $cleaner->update(['manager_id' => $peer->id]);
    $this->actingAs($founder)->postJson($url, $request)->assertUnprocessable();
    $this->getJson($url.'?'.http_build_query($scope))->assertOk()->assertJsonPath('confirmed', null);
    expect(DB::table('review_roster_proposals')->where('organization_id', $org->id)->count())->toBe(4);
    $this->assertDatabaseHas('review_roster_proposals', ['id' => $revertedId, 'previous_id' => $secondId]);
    $this->travelBack();
});

it('requires the full group and stores one canonical batch even when submitted in a different row order', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Batch', 'batch', 'XOF');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $active = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $members = [$active, Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']), Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']), null];
    $employees = [];
    foreach ($members as $index => $member) {
        $employees[] = Employee::create([
            'organization_id' => $org->id, 'staff_no' => 'S'.$index, 'legal_name' => 'Staff '.$index,
            'member_id' => $member?->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01',
        ]);
    }
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Outside', 'outside', 'XOF');
    $foreignLocation = Location::create(['organization_id' => $foreign->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $foreignEmployee = Employee::create(['organization_id' => $foreign->id, 'staff_no' => 'F', 'legal_name' => 'Foreign', 'location_id' => $foreignLocation->id, 'hired_on' => '2026-01-01']);
    $url = "/work/{$org->slug}/performance/review-roster";
    $scope = ['date' => '2026-12-22', 'scope' => 'organization'];
    $preview = $this->actingAs($founder)->getJson($url.'?'.http_build_query($scope))->assertOk()->json();
    $assignments = array_map(function ($employee) use ($employees): array {
        $reviewers = array_values(array_filter(array_slice($employees, 0, 3), fn ($reviewer) => $reviewer->id !== $employee->id));

        return ['employee_id' => $employee->id, 'manager_id' => $reviewers[0]->id, 'peer_id' => $reviewers[1]->id, 'reason' => 'Confirmed reporting line.'];
    }, $employees);
    $request = $scope + ['fingerprint' => $preview['fingerprint'], 'assignments' => $assignments];
    $this->postJson($url, array_replace($request, ['assignments' => array_slice($assignments, 1)]))->assertUnprocessable();
    $duplicate = $assignments;
    $duplicate[0] = $duplicate[1];
    $this->postJson($url, array_replace($request, ['assignments' => $duplicate]))->assertUnprocessable();
    $foreignAssignment = $assignments;
    $foreignAssignment[0]['manager_id'] = $foreignEmployee->id;
    $this->postJson($url, array_replace($request, ['assignments' => $foreignAssignment]))->assertUnprocessable();
    expect(DB::table('review_roster_proposals')->where('organization_id', $org->id)->count())->toBe(0);
    $id = $this->postJson($url, $request)->assertCreated()->json('id');
    $this->postJson($url, array_replace($request, ['assignments' => array_reverse($assignments)]))->assertOk()->assertJsonPath('id', $id);
    expect(DB::table('review_roster_proposal_entries')->where('proposal_id', $id)->count())->toBe(4)
        ->and(DB::table('review_roster_proposals')->where('organization_id', $org->id)->count())->toBe(1);
    $this->travelBack();
});
