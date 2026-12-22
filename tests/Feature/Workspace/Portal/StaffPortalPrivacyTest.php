<?php

namespace Tests\Feature\Workspace\Portal;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Delivery\Actions\CreateProject;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Tests\TestCase;

final class StaffPortalPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_recipient_details_require_portal_management_and_do_not_cross_organizations(): void
    {
        Storage::fake('local');
        $provisioning = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $provisioning->bootstrap($owner, 'Privacy Office', 'privacy-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Example client', 'kind' => 'client', 'status' => 'active',
            'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'PRIV-01', 'name' => 'Example platform',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => now()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $project->forceFill(['client_access' => true])->save();

        $client = User::factory()->create(['email' => 'private-contact@example.test']);
        Storage::disk('local')->put('avatars/portal-fixture.png', 'disposable avatar');
        $client->forceFill(['avatar_path' => 'avatars/portal-fixture.png'])->save();
        $contact = app(CreateContact::class)->handle($org, $actor, [
            'account_id' => $account->id, 'name' => 'Private contact fixture', 'email' => $client->email,
            'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $grant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $client->id,
            'can_approve' => true, 'expires_at' => null,
        ]);

        $ordinary = User::factory()->create();
        $provisioning->addMember($org, $ordinary, 'Ordinary staff', 'member', $actor);
        $other = $provisioning->bootstrap($ordinary, 'Another Office', 'another-office');
        $delivery = $this->withOnly($org, $actor, 'delivery.manage', 'delivery_only');
        $overridingAdministrator = $this->withOnly($org, $actor, 'access.manage', 'access_only');
        $staff = "/work/{$org->slug}/portal";
        $preview = $staff."/preview/{$project->id}?grant={$grant->id}";
        $avatar = $staff."/grants/{$grant->id}/avatar/".PeopleDirectory::version($client);
        $deliveryTab = "/work/{$org->slug}/delivery?project={$project->id}&tab=client";

        $this->actingAs($ordinary)->get($staff)->assertForbidden()->assertDontSee($client->email);
        $this->get($avatar)->assertForbidden();
        $this->get($staff.'/grants/999999/avatar/missing')->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->get($deliveryTab)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('workspace.navigation.canManageClientSpaces', false));
        $this->get("/work/{$other->slug}/portal")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('grants', 0)->has('contacts', 0)->where('workspace.navigation.canManageClientSpaces', true));
        $this->get("/work/{$other->slug}/portal/grants/{$grant->id}/avatar/".PeopleDirectory::version($client))->assertNotFound();

        $this->actingAs($delivery)->get($staff)->assertForbidden()->assertDontSee($client->email);
        $this->get($avatar)->assertForbidden();
        $this->get($preview)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('readOnly', true)
            ->where('workspace.navigation.canManageClientSpaces', false)
            ->where('staffPreview.back', $deliveryTab)
            ->where('staffPreview.backToDelivery', true)
            ->missing('grants')->missing('contacts'))->assertDontSee($client->email);

        foreach ([$owner, $overridingAdministrator] as $manager) {
            $this->actingAs($manager)->get($staff)->assertOk()->assertInertia(fn (Assert $p) => $p
                ->where('canManage', true)
                ->where('workspace.navigation.canManageClientSpaces', true)
                ->where('grants.0.email', $client->email)
                ->where('contacts.0.email', $client->email));
            $this->get($avatar)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->get($preview)->assertOk()->assertInertia(fn (Assert $p) => $p
                ->where('readOnly', true)
                ->where('staffPreview.back', $staff)
                ->where('staffPreview.backToDelivery', false));
        }

        $this->actingAs($client)->get("/portal/{$org->slug}/projects/{$project->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('access.canApprove', true));
    }

    private function withOnly(Organization $org, Membership $actor, string $permission, string $code): User
    {
        $person = User::factory()->create();
        $role = Role::query()->create(['organization_id' => $org->id, 'code' => $code, 'title' => $code]);
        $key = Permission::query()->where('organization_id', $org->id)->where('code', $permission)->sole();
        $role->permissions()->attach($key->id, ['organization_id' => $org->id]);
        app(OrganizationProvisioning::class)->addMember($org, $person, $person->name, $code, $actor);

        return $person;
    }
}
