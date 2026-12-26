<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Delivery\Actions\CreateProject;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;

it('revokes only the intended project grant through separately authorized and reasoned action', function (): void {
    $this->withoutVite();
    $provision = app(OrganizationProvisioning::class);
    $owner = User::factory()->create();
    $org = $provision->bootstrap($owner, 'Project access', 'project-access-revoke');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $client = User::factory()->create();
    $other = User::factory()->create();
    $reader = User::factory()->create();
    $role = Role::create(['organization_id' => $org->id, 'code' => 'project_reader', 'title' => 'Project reader']);
    foreach (['access.client_accounts.view', 'access.client_projects.view'] as $code) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    $provision->addMember($org, $reader, $reader->name, 'project_reader', $actor);
    $account = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Client account', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
    $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $account->id, 'name' => $client->name, 'email' => $client->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
    $grants = [];
    foreach (['A', 'B'] as $code) {
        $p = app(CreateProject::class)->handle($org, $actor, ['account_id' => $account->id, 'contract_id' => null, 'code' => 'PROJECT-'.$code, 'name' => 'Project '.$code, 'manager_id' => $actor->id, 'status' => 'active', 'starts' => now()->toDateString(), 'ends' => null, 'currency' => 'XOF']);
        $p->forceFill(['client_access' => true])->save();
        $grants[] = app(GrantPortalAccess::class)->handle($org, $actor, ['project_id' => $p->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'can_approve' => false, 'expires_at' => null]);
    }
    $path = '/work/'.$org->slug.'/access/client-accounts';
    $revoke = $path.'/'.$client->id.'/projects/'.$grants[0]->id.'/revoke';
    $this->actingAs($reader)->postJson($revoke, ['reason' => 'Test'])->assertForbidden();
    $this->get($path.'?client='.$client->id.'&detail=projects')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canRevokeProjects', false));
    $this->actingAs($owner)->postJson($revoke, ['reason' => ''])->assertUnprocessable();
    $this->postJson($path.'/'.$other->id.'/projects/'.$grants[0]->id.'/revoke', ['reason' => 'Wrong client'])->assertNotFound();
    expect($grants[0]->fresh()->revoked_at)->toBeNull();
    $this->from($path.'?client='.$client->id.'&detail=projects')->post($revoke, ['reason' => 'Project finished'])->assertRedirect();
    expect($grants[0]->fresh()->revoked_at)->not->toBeNull()->and($grants[1]->fresh()->revoked_at)->toBeNull();
    $audit = DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'portal.access.revoked')->sole();
    expect(json_decode($audit->changes, true)['reason'])->toBe('Project finished');
    $this->postJson($revoke, ['reason' => 'Repeated'])->assertUnprocessable();
    $this->actingAs($client)->get('/portal/'.$org->slug.'/projects/'.$grants[0]->project_id)->assertForbidden();
    $this->get('/portal/'.$org->slug.'/projects/'.$grants[1]->project_id)->assertOk();
});
