<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('locks a current global permission witness and rejects expired, unit-only, foreign or unverified grants', function () {
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Witness', 'witness', 'XOF');
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Witness foreign', 'witness-foreign', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $actorUser = User::factory()->create();
    $actor = Membership::create(['organization_id' => $org->id, 'user_id' => $actorUser->id, 'status' => 'active']);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'A', 'name' => 'Unit A']);
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->firstOrFail();
    // Choose a test-only permission and role pivot to avoid assuming seed role composition.
    $permission = DB::table('permissions')->insertGetId(['organization_id' => $org->id, 'code' => 'test.witness', 'description' => 'Synthetic permission']);
    $pivot = DB::table('role_permissions')->insertGetId(['organization_id' => $org->id, 'role_id' => $role->id, 'permission_id' => $permission]);
    $assignment = DB::table('role_assignments')->insertGetId(['organization_id' => $org->id, 'member_id' => $actor->id, 'role_id' => $role->id, 'unit_id' => $unit->id, 'granted_by' => $owner->id, 'starts' => now()->subHour(), 'ends' => null]);
    $access = app(AccessControl::class);
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    DB::table('role_assignments')->where('id', $assignment)->update(['unit_id' => null]);
    expect(DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness'))->id)->toBe($actor->id)
        ->and(fn () => DB::transaction(fn () => $access->lockGlobalPermission($other, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    DB::table('role_assignments')->where('id', $assignment)->update(['ends' => now()]);
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    DB::table('role_assignments')->where('id', $assignment)->update(['ends' => null]);
    $actorUser->forceFill(['email_verified_at' => null])->save();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    $actorUser->forceFill(['email_verified_at' => now()])->save();
    Membership::query()->whereKey($actor->id)->update(['status' => 'suspended']);
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    Membership::query()->whereKey($actor->id)->update(['status' => 'active']);
    DB::table('role_permissions')->where('id', $pivot)->delete();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $actor, 'test.witness')))->toThrow(AuthorizationException::class);
    expect(DB::transaction(fn () => $access->lockGlobalPermission($org, $owner, 'test.witness'))->id)->toBe($owner->id);
});
