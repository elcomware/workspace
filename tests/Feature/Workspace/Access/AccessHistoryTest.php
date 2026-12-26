<?php

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('reads only authorized selected access history with bounded pages and a projected payload', function (): void {
    $owner = User::factory()->create(['name' => 'Synthetic reviewer']);
    $reader = User::factory()->create();
    $otherOwner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'History test', 'history-test', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($otherOwner, 'Other history', 'other-history', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $otherActor = Membership::query()->where('organization_id', $other->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $reader->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'history_reader', 'title' => 'History reader']);
    $codes = Permission::query()->where('organization_id', $org->id)->whereIn('code', ['access.roles.view', 'access.role_assignments.view'])->pluck('id');
    $role->permissions()->attach($codes->mapWithKeys(fn ($id) => [$id => ['organization_id' => $org->id]])->all());
    $assignment = app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id]);
    $audit = app(AuditTrail::class);
    $audit->record($org, $actor, 'role.created', 'role', $role->id, ['title' => 'History reader', 'unexpected' => 'Private metadata']);
    for ($i = 0; $i < 21; $i++) {
        $audit->record($org, $actor, 'role.canonical_permissions_updated', 'role', $role->id, ['added' => ['access.roles.view'], 'removed' => [], 'reason' => 'Reviewed change '.$i, 'unexpected' => 'Private metadata']);
    }
    $audit->record($other, $otherActor, 'role.canonical_permissions_updated', 'role', $role->id, ['reason' => 'Other tenant metadata']);
    $audit->record($org, $actor, 'unrelated.event', 'role', $role->id, ['reason' => 'Unrelated metadata']);
    $base = '/work/'.$org->slug.'/access';
    $rolePath = $base.'/roles/'.$role->id.'/history';
    $assignmentPath = $base.'/role-assignments/'.$assignment->id.'/history';
    $this->actingAs($reader)->getJson($rolePath)->assertForbidden();
    $this->getJson($assignmentPath)->assertForbidden();
    $auditRole = Role::create(['organization_id' => $org->id, 'code' => 'audit_reader', 'title' => 'Audit reader']);
    $auditCode = Permission::query()->where('organization_id', $org->id)->where('code', 'audit.view')->sole();
    $auditRole->permissions()->attach([$auditCode->id => ['organization_id' => $org->id]]);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'history_unit', 'name' => 'History unit']);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $auditRole->id, 'unit_id' => $unit->id]);
    $this->getJson($rolePath)->assertForbidden();
    $auditOnlyUser = User::factory()->create();
    $auditOnly = Membership::create(['organization_id' => $org->id, 'user_id' => $auditOnlyUser->id, 'status' => 'active']);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $auditOnly->id, 'role_id' => $auditRole->id]);
    $this->actingAs($auditOnlyUser)->getJson($rolePath)->assertForbidden();
    $this->getJson($assignmentPath)->assertForbidden();
    $this->actingAs($otherOwner)->getJson($rolePath)->assertNotFound();
    $this->actingAs($owner)->getJson($rolePath)->assertOk()->assertJsonCount(20, 'events')->assertJsonPath('hasMore', true)
        ->assertJsonPath('events.0.actor', 'Synthetic reviewer')->assertJsonPath('events.0.action', 'role.canonical_permissions_updated')
        ->assertJsonPath('events.0.reason', 'Reviewed change 20')->assertJsonPath('events.0.addedCount', 1)
        ->assertJsonMissingPath('events.0.changes')->assertJsonMissingPath('events.0.request_id')
        ->assertDontSee('Private metadata')->assertDontSee('Other tenant metadata')->assertDontSee('Unrelated metadata');
    $this->getJson($rolePath.'?page=2')->assertOk()->assertJsonCount(2, 'events')->assertJsonPath('hasMore', false)->assertJsonPath('events.1.action', 'role.created');
    $this->getJson($assignmentPath)->assertOk()->assertJsonCount(1, 'events')->assertJsonPath('events.0.action', 'role.assigned');
    $this->delete($base.'/role-assignments/'.$assignment->id)->assertRedirect();
    $this->getJson($assignmentPath)->assertOk()->assertJsonCount(2, 'events')->assertJsonPath('events.0.action', 'role.revoked');
});
