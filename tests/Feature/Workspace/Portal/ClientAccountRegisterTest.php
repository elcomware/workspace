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
use Modules\Portal\Actions\RevokePortalAccess;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Queries\ClientAccountRegister;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;

it('lists real distinct client identities only for separate delegated account view and refuses foreign identities', function (): void {
    $this->withoutVite();
    $provision = app(OrganizationProvisioning::class);
    $owner = User::factory()->create();
    $org = $provision->bootstrap($owner, 'Client register', 'client-register');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $client = User::factory()->create(['name' => 'Synthetic joint client']);
    $ordinary = User::factory()->create();
    $provision->addMember($org, $ordinary, $ordinary->name, 'people_officer', $actor);
    $account = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Client account', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
    $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $account->id, 'name' => $client->name, 'email' => $client->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
    foreach (['A', 'B'] as $code) {
        $project = app(CreateProject::class)->handle($org, $actor, ['account_id' => $account->id, 'contract_id' => null, 'code' => 'CLIENT-'.$code, 'name' => 'Private project title '.$code, 'manager_id' => $actor->id, 'status' => 'active', 'starts' => now()->toDateString(), 'ends' => null, 'currency' => 'XOF']);
        $project->forceFill(['client_access' => true])->save();
        app(GrantPortalAccess::class)->handle($org, $actor, ['project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'can_approve' => true, 'expires_at' => null]);
    }
    $path = '/work/'.$org->slug.'/access/client-accounts';
    $this->actingAs($ordinary)->get($path)->assertForbidden()->assertDontSee($client->email);
    $this->actingAs($owner)->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/client-accounts')->where('register.stats.clients', 1)->where('register.stats.projects', 1)->where('register.rows.0.id', $client->id)->where('register.rows.0.projects', 2)->where('register.rows.0.purchases', 0)->where('register.selected.id', $client->id)->where('workspace.navigation.canViewClientAccounts', true))->assertDontSee('Private project title');
    $this->get($path.'?client='.$ordinary->id)->assertNotFound();
    $this->get($path.'?client='.$client->id.'&detail=projects')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('canViewProjects', true)->has('projectAccess.rows', 2)
            ->where('projectAccess.rows.0.name', 'Private project title B')->where('projectAccess.rows.0.state', 'available')
            ->where('projectAccess.rows.0.canApprove', true));
    $this->get($path.'?client='.$ordinary->id.'&detail=projects')->assertNotFound();
    $this->get($path.'?client='.$client->id.'&detail=purchases')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('canViewPurchases', true)->has('purchaseAccess.rows', 0));
    $grant = PortalAccess::query()->where('organization_id', $org->id)->where('project_id', $project->id)->sole();
    app(RevokePortalAccess::class)->handle($org, $actor, $grant);
    $this->get($path.'?client='.$client->id.'&detail=projects')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('projectAccess.rows.0.state', 'revoked')->where('projectAccess.rows.0.canApprove', false));
    $project->forceFill(['client_access' => false])->save();
    $this->get($path.'?client='.$client->id.'&detail=projects')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('projectAccess.rows.0.name', null));
    $project->forceFill(['client_access' => true])->save();
    $this->get($path.'?source=purchases')->assertOk()->assertInertia(fn (Assert $p) => $p->has('register.rows', 0)->where('register.total', 0));
    $permission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.client_accounts.view')->sole();
    $role = Role::create(['organization_id' => $org->id, 'code' => 'client_register_reader', 'title' => 'Client register reader']);
    $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    $reader = User::factory()->create();
    $provision->addMember($org, $reader, $reader->name, 'client_register_reader', $actor);
    $this->actingAs($reader)->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.navigation.canViewClientAccounts', true)->where('workspace.navigation.canViewStaffAccounts', false));
    $this->get('/work/'.$org->slug.'/access/staff-accounts')->assertForbidden();
    $this->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->where('canViewPurchases', false)->where('purchaseAccess', null));
    $this->get($path.'?client='.$client->id.'&detail=purchases')->assertForbidden();
    $this->get($path.'?client='.$client->id.'&detail=projects')->assertForbidden();
    $this->actingAs($client)->get($path)->assertNotFound();

    // A populated page is a bounded register, not a per-client portal lookup.
    $directory = app(ClientAccountRegister::class);
    DB::enableQueryLog();
    $directory->read($org, '', 'all', 1, $client->id);
    $small = count(DB::getQueryLog());
    DB::disableQueryLog();
    for ($index = 0; $index < 22; $index++) {
        $extra = User::factory()->create();
        $extraContact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $account->id, 'name' => $extra->name, 'email' => $extra->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
        app(GrantPortalAccess::class)->handle($org, $actor, ['project_id' => $project->id, 'contact_id' => $extraContact->id, 'user_id' => $extra->id, 'can_approve' => false, 'expires_at' => null]);
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    $large = $directory->read($org, '', 'all', 1, $client->id);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($large['total'])->toBe(23)->and($large['rows'])->toHaveCount(20)->and($queries)->toBe($small)->and($queries)->toBeLessThanOrEqual(4);
});
