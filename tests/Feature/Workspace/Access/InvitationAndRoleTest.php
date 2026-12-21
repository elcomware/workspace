<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\AcceptInvitation;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\Role;

it('stores only invitation token hashes and redeems once for matching email', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $createInvite = app(CreateInvitation::class);
    $acceptInvite = app(AcceptInvitation::class);

    $owner = User::factory()->create();
    $invitee = User::factory()->create(['email' => 'invitee@example.org']);
    $wrongUser = User::factory()->create(['email' => 'someone.else@example.org']);

    $org = $bootstrap->handle($owner, 'Studio One', 'studio-one', 'XOF');
    $ownerMember = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $editorRole = Role::query()->where('organization_id', $org->id)->where('code', 'cms_editor')->firstOrFail();

    $result = $createInvite->handle($org, $ownerMember, [
        'email' => 'Invitee@Example.org',
        'role_id' => $editorRole->id,
        'expires_days' => 5,
    ]);

    $plainToken = $result['plainToken'];
    $invitation = $result['invitation']->fresh();

    expect($invitation)->not->toBeNull()
        ->and($invitation?->token_hash)->toBe(hash('sha256', $plainToken))
        ->and($invitation?->token_hash)->not->toBe($plainToken);

    // Wrong email cannot accept
    expect(fn () => $acceptInvite->handle($wrongUser, $plainToken))
        ->toThrow(ValidationException::class);

    // Matching verified user accepts via HTTP
    $this->actingAs($invitee)
        ->post("/invitations/{$plainToken}/accept")
        ->assertRedirect("/work/{$org->slug}/access");

    expect(Membership::query()->where('organization_id', $org->id)->where('user_id', $invitee->id)->where('status', 'active')->exists())
        ->toBeTrue();

    // Replay is rejected
    expect(fn () => $acceptInvite->handle($invitee, $plainToken))
        ->toThrow(ValidationException::class);

    // Expired invitation is rejected
    $expired = $createInvite->handle($org, $ownerMember, [
        'email' => 'late@example.org',
        'role_id' => $editorRole->id,
    ]);
    Invitation::query()->whereKey($expired['invitation']->id)->update(['expires_at' => now()->subMinute()]);
    $lateUser = User::factory()->create(['email' => 'late@example.org']);

    expect(fn () => $acceptInvite->handle($lateUser, $expired['plainToken']))
        ->toThrow(ValidationException::class);
});

it('scopes role assignments by unit and grant window', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $createUnit = app(CreateUnit::class);
    $assign = app(GrantRoleAssignment::class);
    $access = app(AccessControl::class);

    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $org = $bootstrap->handle($owner, 'Scoped Org', 'scoped-org', 'XOF');
    $ownerMember = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $unitA = $createUnit->handle($org, $ownerMember, ['code' => 'A', 'name' => 'Unit A']);
    $unitB = $createUnit->handle($org, $ownerMember, ['code' => 'B', 'name' => 'Unit B']);

    $staffMember = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $staff->id,
        'status' => 'active',
    ]);
    $opsRole = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->firstOrFail();

    $assignment = $assign->handle($org, $ownerMember, [
        'member_id' => $staffMember->id,
        'role_id' => $opsRole->id,
        'unit_id' => $unitA->id,
        'starts' => now()->subHour()->toISOString(),
        'ends' => now()->addDay()->toISOString(),
    ]);

    expect($access->hasPermission($staff, $org, 'units.manage', $unitA->id))->toBeTrue()
        ->and($access->hasPermission($staff, $org, 'units.manage', $unitB->id))->toBeFalse()
        ->and($access->hasPermission($staff, $org, 'units.manage', null))->toBeFalse();

    // Expiring the grant revokes permission immediately
    $assignment->update(['ends' => now()->subMinute()]);
    expect($access->hasPermission($staff, $org, 'units.manage', $unitA->id))->toBeFalse();
});
