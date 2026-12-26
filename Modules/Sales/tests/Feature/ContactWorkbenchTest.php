<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(TestCase::class, RefreshDatabase::class);

it('returns a bounded account choice and scoped contact and account profiles without inferring consent from enquiries', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Desk', 'desk');
    $otherUser = User::factory()->create();
    $other = app(OrganizationProvisioning::class)->bootstrap($otherUser, 'Other desk', 'other-desk');
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Anchor institution', 'kind' => 'institution', 'status' => 'active']);
    $foreign = Account::create(['organization_id' => $other->id, 'name' => 'Anchor foreign', 'kind' => 'client', 'status' => 'prospect']);
    foreach (range(1, 25) as $i) {
        Account::create(['organization_id' => $org->id, 'name' => 'Choice '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'kind' => 'client', 'status' => 'active']);
    }
    $person = Contact::create(['organization_id' => $org->id, 'account_id' => $account->id, 'name' => 'Actual person', 'email' => 'person@example.test', 'job_title' => 'Manager']);
    $foreignPerson = Contact::create(['organization_id' => $other->id, 'account_id' => $foreign->id, 'name' => 'Foreign person']);
    $enquiry = Enquiry::create(['organization_id' => $org->id, 'sender' => 'Unlinked sender', 'email' => 'person@example.test', 'channel' => 'email', 'status' => 'new', 'received_at' => now(), 'needs' => 'Support']);

    actingAs($user);
    $base = '/work/desk/sales/directory';
    getJson($base.'/accounts')->assertOk()->assertJsonCount(20, 'accounts')->assertJsonPath('more', true);
    getJson($base.'/accounts?search=Anchor')->assertOk()->assertJsonCount(1, 'accounts')
        ->assertJsonPath('accounts.0.id', $account->id);
    getJson($base.'/accounts?search=%25')->assertOk()->assertJsonCount(0, 'accounts');
    getJson($base.'/profile/c'.$person->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('contact.name', 'Actual person')->assertJsonPath('contact.consent_at', null)
        ->assertJsonPath('account.id', $account->id)->assertJsonPath('enquiry_count', 0)->assertJsonCount(0, 'enquiries');
    getJson($base.'/profile/a'.$account->id)->assertOk()->assertJsonPath('people_count', 1)
        ->assertJsonPath('people.0.id', $person->id);
    getJson($base.'/profile/e'.$enquiry->id)->assertOk()->assertJsonPath('contact', null)->assertJsonPath('account', null)
        ->assertJsonPath('lead.id', 'e'.$enquiry->id);
    getJson($base.'/profile/c'.$foreignPerson->id)->assertNotFound();
    get('/work/desk/sales?view=contacts&open=c'.$person->id)->assertInertia(fn ($page) => $page->has('accounts', 0));
    postJson('/work/desk/sales/duplicate-advisory', ['contacts' => ['person@example.test']])->assertOk()->assertExactJson(['matches' => [0]]);
    getJson($base.'/profile/a'.$foreign->id)->assertNotFound();
    getJson('/work/other-desk/sales/directory/accounts')->assertNotFound();
    $reader = User::factory()->create();
    $membership = Membership::create(['organization_id' => $org->id, 'user_id' => $reader->id, 'status' => 'active']);
    actingAs($reader);
    getJson($base.'/profile/c'.$person->id)->assertForbidden();
    $role = Role::create(['organization_id' => $org->id, 'code' => 'contact_reader', 'title' => 'Contact reader']);
    $permission = Permission::where('organization_id', $org->id)->where('code', 'sales.contacts.view')->sole();
    $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    $role->assignments()->create(['organization_id' => $org->id, 'member_id' => $membership->id, 'unit_id' => null, 'granted_by' => Membership::where('organization_id', $org->id)->where('user_id', $user->id)->sole()->id, 'starts' => now()->subMinute(), 'ends' => null]);
    getJson($base.'/profile/c'.$person->id)->assertOk();
    post('/work/desk/sales/contacts', ['name' => 'Not permitted', 'account_id' => $account->id])->assertForbidden();
    post('/work/desk/sales/accounts', ['name' => 'Not permitted', 'kind' => 'client', 'status' => 'active'])->assertForbidden();
    actingAs($otherUser);
    getJson($base.'/profile/c'.$person->id)->assertNotFound();
});

it('creates real contact and account records without creating an enquiry and rejects a foreign account', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Desk', 'desk');
    $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other desk', 'other-desk');
    $foreign = Account::create(['organization_id' => $other->id, 'name' => 'Foreign', 'kind' => 'client', 'status' => 'active']);
    actingAs($user);
    $base = '/work/desk/sales';
    post($base.'/accounts', ['name' => 'New institution', 'kind' => 'institution', 'status' => 'prospect'])->assertSessionHasNoErrors();
    $account = Account::where('organization_id', $org->id)->where('name', 'New institution')->sole();
    expect($account->client_number)->not->toBeNull()->and($account->short_code)->not->toBeNull();
    post($base.'/contacts', ['name' => 'Standalone', 'account_id' => $account->id, 'consented' => false])->assertSessionHasNoErrors();
    $contact = Contact::where('organization_id', $org->id)->where('name', 'Standalone')->sole();
    expect($contact->consent_at)->toBeNull()->and(Enquiry::where('organization_id', $org->id)->count())->toBe(0);
    post($base.'/contacts', ['name' => 'Wrong tenant', 'account_id' => $foreign->id])->assertSessionHasErrors('account_id');
    expect(Contact::where('organization_id', $org->id)->count())->toBe(1);
});
