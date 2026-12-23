<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;

it('renders Delivery and the client portal after changing to French regional formatting', function () {
    $staff = User::factory()->create(['locale' => 'en-GB']);
    $client = User::factory()->create(['locale' => 'en-GB']);
    $organization = app(BootstrapOrganization::class)->handle($staff, 'Regional Studio', 'regional-studio', 'EUR');
    $actor = Membership::query()->where('organization_id', $organization->id)->firstOrFail();
    $account = app(CreateAccount::class)->handle($organization, $actor, [
        'name' => 'Regional Client', 'kind' => 'client', 'status' => 'active',
        'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $contact = app(CreateContact::class)->handle($organization, $actor, [
        'account_id' => $account->id, 'name' => 'Regional Contact', 'email' => $client->email,
        'phone' => null, 'job_title' => null, 'consented' => true,
    ]);
    $project = app(CreateProject::class)->handle($organization, $actor, [
        'account_id' => $account->id, 'contract_id' => null, 'code' => 'REGIONAL-01', 'name' => 'Regional project',
        'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-12-21',
        'ends' => '2027-01-21', 'currency' => 'EUR',
    ]);
    $project->forceFill(['client_access' => true])->save();
    app(GrantPortalAccess::class)->handle($organization, $actor, [
        'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $client->id,
        'can_approve' => false, 'expires_at' => null,
    ]);

    $staff->update(['locale' => 'fr-FR']);
    $client->update(['locale' => 'fr-FR']);

    $this->actingAs($staff->fresh())
        ->get("/work/{$organization->slug}/delivery?project={$project->id}&tab=budget")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('delivery/project')
            ->where('auth.user.locale', 'fr-FR')
            ->where('organization.currency', 'EUR'));

    $this->actingAs($client->fresh())
        ->get("/portal/{$organization->slug}/projects/{$project->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/project')
            ->where('auth.user.locale', 'fr-FR'));
});
