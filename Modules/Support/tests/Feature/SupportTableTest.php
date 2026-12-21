<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Support\Models\Ticket;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('pages filtered Support tickets in the requested order', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Delivery Studio', 'delivery-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/delivery-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'Pilot', 'account_id' => $account, 'manager_id' => $owner->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $id = app(ClientProjects::class)->projects($org->id)[0]->id;

    foreach (['Gamma', 'Alpha', 'Beta', 'Archived'] as $title) {
        Ticket::create(['organization_id' => $org->id, 'project_id' => $id, 'subject' => $title, 'details' => 'Shipping details', 'priority' => 2, 'status' => $title === 'Archived' ? 'resolved' : 'open']);
    }
    $url = $base.'/support?table='.urlencode((string) json_encode(['search' => 'shipping', 'filters' => ['status' => ['Open']], 'page' => 2, 'perPage' => 1, 'sort' => ['key' => 'title', 'dir' => 'desc']]));
    get($url)->assertInertia(fn ($page) => $page->where('ticketState.total', 3)->where('ticketState.page', 2)->has('tickets', 1)->where('tickets.0.title', 'Beta')->has('ticketState.facets.status', 2));

    $target = Ticket::where('subject', 'Alpha')->sole();
    get($url.'&open='.$target->id, ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'support/index', 'X-Inertia-Partial-Data' => 'tickets,ticketState'])
        ->assertOk()->assertJsonPath('props.ticketState.page', 3)->assertJsonCount(1, 'props.tickets')
        ->assertJsonPath('props.tickets.0.title', 'Alpha')->assertJsonMissingPath('props.projects');
    get($base.'/support?table='.urlencode((string) json_encode(['search' => 'Pilot', 'filters' => ['project' => ['Pilot']]])))
        ->assertInertia(fn ($page) => $page->where('ticketState.total', 4));
});
