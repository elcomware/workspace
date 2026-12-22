<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('pages filtered Sales contacts in the requested order', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Delivery Studio', 'delivery-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/delivery-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));

    foreach (['Gamma', 'Élise', 'Beta', 'Other'] as $name) {
        post($base.'/sales/contacts', ['name' => $name, 'email' => Str::slug($name).'@'.($name === 'Other' ? 'outside' : 'studio').'.example', 'account_id' => $account])->assertSessionHasNoErrors();
    }
    $contact = Contact::where('name', 'Gamma')->sole();
    $url = $base.'/sales?view=contacts&table='.urlencode((string) json_encode(['search' => 'studio', 'filters' => ['stage' => ['Contact']], 'page' => 2, 'perPage' => 1, 'sort' => ['key' => 'name', 'dir' => 'asc']]));
    get($url)->assertInertia(fn ($page) => $page->where('contactPage.state.total', 3)->where('contactPage.state.page', 2)->has('contactPage.ids', 1)->where('contactPage.ids.0', 'c'.$contact->id)->has('contacts', 1)->where('contacts.0.name', 'Gamma')->missing('duplicateChecks'));

    foreach (['gamma@studio.example', 'GAMMA@studio.example'] as $i => $address) {
        $latest = Enquiry::create([
            'organization_id' => $org->id, 'owner_id' => $owner->id, 'sender' => 'New name '.$i,
            'channel' => 'email', 'email' => $address, 'status' => 'new',
            'received_at' => now()->subDays(1 - $i), 'needs' => 'Support', 'brief' => ['source' => 'Referral'],
        ]);
    }
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'sales/index', 'X-Inertia-Partial-Data' => 'contactPage,contacts,leads,quotes'];
    get($base.'/sales?view=contacts&table='.urlencode((string) json_encode(['perPage' => 1, 'sort' => ['key' => 'follow', 'dir' => 'desc']])), $headers)
        ->assertOk()->assertJsonPath('props.contactPage.state.total', 4)
        ->assertJsonPath('props.contactPage.counts.e'.$latest->id, 2)
        ->assertJsonCount(1, 'props.leads')->assertJsonCount(0, 'props.contacts')
        ->assertJsonPath('props.leads.0.name', 'New name 1')->assertJsonMissingPath('props.accounts');
    get($base.'/sales?view=contacts', array_merge($headers, ['X-Inertia-Partial-Data' => 'duplicateChecks']))
        ->assertOk()->assertJsonMissingPath('props.duplicateChecks');
});
