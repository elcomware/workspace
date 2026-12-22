<?php

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\MembershipRoles;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\Role;

it('loads member display names in one scoped query with the original fallback', function () {
    $owner = User::factory()->create(['name' => 'Owner Profile']);
    $org = app(BootstrapOrganization::class)->handle($owner, 'Directory QA', 'directory-qa');
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other QA', 'directory-other');
    $first = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $secondUser = User::factory()->create(['name' => 'Fallback Name']);
    $second = Membership::create(['organization_id' => $org->id, 'user_id' => $secondUser->id, 'status' => 'active']);
    Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'inactive']);
    $foreign = Membership::query()->where('organization_id', $other->id)->firstOrFail();
    MemberProfile::query()->updateOrCreate(['organization_id' => $org->id, 'member_id' => $first->id], ['display_name' => 'Preferred Name', 'theme' => 'light', 'notify' => []]);
    MemberProfile::query()->updateOrCreate(['organization_id' => $org->id, 'member_id' => $second->id], ['display_name' => '', 'theme' => 'light', 'notify' => []]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $names = app(MemberDirectory::class)->displayNames($org->id);
        $count = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($count)->toBe(1)->and($names)->toBe([$first->id => 'Preferred Name', $second->id => 'Fallback Name'])
        ->and(array_key_exists($foreign->id, $names))->toBeFalse();
});

it('loads earliest current role titles in one scoped query, excluding expired future inactive and foreign roles', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Roles QA', 'roles-qa');
    $foreignOrg = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign QA', 'roles-other');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $staff = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $former = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'inactive']);
    $foreign = Membership::query()->where('organization_id', $foreignOrg->id)->firstOrFail();
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
    $volunteer = Role::query()->where('organization_id', $org->id)->where('code', 'volunteer')->firstOrFail();
    $grant = app(GrantRoleAssignment::class);
    $grant->handle($org, $actor, ['member_id' => $staff->id, 'role_id' => $volunteer->id, 'starts' => now()->subDays(5)->toDateTimeString(), 'ends' => now()->subDays(1)->toDateTimeString()]);
    $grant->handle($org, $actor, ['member_id' => $staff->id, 'role_id' => $volunteer->id, 'starts' => now()->addDay()->toDateTimeString()]);
    $grant->handle($org, $actor, ['member_id' => $staff->id, 'role_id' => $role->id, 'starts' => now()->subMinute()->toDateTimeString()]);
    $grant->handle($org, $actor, ['member_id' => $staff->id, 'role_id' => $volunteer->id]);
    $grant->handle($org, $actor, ['member_id' => $former->id, 'role_id' => $role->id]);
    $roles = app(MembershipRoles::class);
    $expected = [$actor->id => $roles->primaryRoleTitle($actor->user_id, $org->id), $staff->id => $roles->primaryRoleTitle($staff->user_id, $org->id)];
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $titles = $roles->primaryRoleTitles($org->id, [$actor->id, $staff->id, $former->id, $foreign->id]);
        $count = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($count)->toBe(1)->and($titles)->toBe($expected)->and($titles[$staff->id])->toBe('Member');
});
