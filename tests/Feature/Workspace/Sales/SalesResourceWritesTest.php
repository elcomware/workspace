<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;

it('delegates separate account and contact creation and account short-code editing', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Directory operations', 'directory-operations');
    $actor = Membership::where('organization_id', $org->id)->sole();
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Synthetic client', 'kind' => 'client', 'status' => 'active']);
    $permissions = Permission::where('organization_id', $org->id)->whereIn('code', ['sales.contacts.view', 'sales.contacts.create', 'sales.accounts.view', 'sales.accounts.create', 'sales.accounts.update', 'access.client_accounts.view'])->get()->keyBy('code');
    expect($permissions)->toHaveCount(6);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'directory_operator', 'title' => 'Directory operator']);
    $member = User::factory()->create();
    $provision->addMember($org, $member, $member->name, $role->code, $actor);
    $assign = function (array $codes) use ($role, $permissions, $org): void {
        $role->permissions()->sync(collect($codes)->mapWithKeys(fn ($code) => [$permissions[$code]->id => ['organization_id' => $org->id]])->all());
    };
    $base = '/work/'.$org->slug.'/sales';
    $accountInput = ['name' => 'Delegated account', 'kind' => 'client', 'status' => 'active'];
    $contactInput = ['name' => 'Delegated contact', 'account_id' => $account->id, 'email' => 'delegated-contact@example.test'];
    Enquiry::create(['organization_id' => $org->id, 'sender' => 'Synthetic restricted enquiry', 'email' => 'restricted-enquiry@example.test', 'channel' => 'email', 'status' => 'new', 'received_at' => now(), 'needs' => 'Private sales brief']);
    $this->actingAs($member);
    $assign(['access.client_accounts.view']);
    $this->post($base.'/accounts', $accountInput)->assertForbidden();
    $this->post($base.'/contacts', $contactInput)->assertForbidden();
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'NEW'])->assertForbidden();
    $assign(['sales.contacts.view', 'sales.contacts.create']);
    $this->post($base.'/contacts', $contactInput)->assertForbidden();
    $assign(['sales.contacts.view', 'sales.accounts.view', 'sales.contacts.create']);
    $this->get($base.'?view=contacts')->assertInertia(fn (Assert $page) => $page->where('salesAccess.contactsCreate', true)->where('salesAccess.accountsCreate', false));
    $this->post($base.'/contacts', $contactInput)->assertRedirect()->assertSessionHasNoErrors();
    expect(Contact::where('organization_id', $org->id)->where('name', 'Delegated contact')->count())->toBe(1);
    $this->postJson($base.'/duplicate-advisory', ['scope' => 'contacts', 'contacts' => ['delegated-contact@example.test', 'restricted-enquiry@example.test']])->assertOk()->assertExactJson(['matches' => [0]]);
    $this->postJson($base.'/duplicate-advisory', ['contacts' => ['restricted-enquiry@example.test']])->assertForbidden();
    $this->post($base.'/accounts', $accountInput)->assertForbidden();
    $assign(['sales.contacts.view', 'sales.accounts.view', 'sales.accounts.create']);
    $this->get($base.'?view=contacts')->assertInertia(fn (Assert $page) => $page->where('salesAccess.accountsCreate', true)->where('salesAccess.contactsCreate', false));
    $this->post($base.'/accounts', $accountInput)->assertRedirect()->assertSessionHasNoErrors();
    expect(Account::where('organization_id', $org->id)->where('name', 'Delegated account')->count())->toBe(1);
    $this->post($base.'/contacts', $contactInput)->assertForbidden();
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'NEW'])->assertForbidden();
    $assign(['sales.accounts.view', 'sales.accounts.update']);
    $this->getJson($base.'/account-short-codes')->assertOk();
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'NEW'])->assertOk()->assertJsonPath('short_code', 'NEW');
    $this->post($base.'/accounts', $accountInput)->assertForbidden();
    $assign(['sales.accounts.view']);
    $this->patchJson($base.'/accounts/'.$account->id.'/short-code', ['short_code' => 'BAD'])->assertForbidden();
});
