<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Support\Models\Ticket;
use Modules\Support\Models\TicketReply;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('bounds the default inbox and still finds old tickets by reference and reply text', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Support Budget', 'support-budget');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($owner);
    $base = '/work/support-budget';
    post($base.'/sales/accounts', ['name' => 'Budget Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'Budget project', 'account_id' => $account, 'manager_id' => $member->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $project = app(ClientProjects::class)->projects($org->id)[0]->id;
    $old = Ticket::create(['organization_id' => $org->id, 'project_id' => $project, 'subject' => 'Old ticket', 'details' => 'Old complete text', 'reference' => 'QA-SUPPORT-001', 'priority' => 2, 'status' => 'open', 'assigned_to' => $member->id]);
    TicketReply::create(['organization_id' => $org->id, 'ticket_id' => $old->id, 'author' => 'QA client', 'from_client' => true, 'body' => 'needle-in-old-reply']);
    foreach (range(1, 24) as $i) {
        $ticket = Ticket::create(['organization_id' => $org->id, 'project_id' => $project, 'subject' => 'Recent '.$i, 'details' => str_repeat('Synthetic content ', 50), 'priority' => 3, 'status' => 'open']);
        TicketReply::create(['organization_id' => $org->id, 'ticket_id' => $ticket->id, 'author' => 'QA client', 'from_client' => true, 'body' => str_repeat('Synthetic reply ', 50)]);
    }
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'support/index', 'X-Inertia-Partial-Data' => 'tickets,ticketState'];
    DB::enableQueryLog();
    DB::flushQueryLog();
    $response = get($base.'/support', $headers)->assertOk();
    $smallCount = count(DB::getQueryLog());
    $smallBytes = strlen((string) $response->getContent());
    DB::disableQueryLog();
    $response->assertJsonCount(10, 'props.tickets')->assertJsonPath('props.ticketState.total', 25);
    $response->assertDontSee('needle-in-old-reply');
    get($base.'/support?open=9223372036854775808', $headers)->assertOk()->assertJsonPath('props.ticketState.page', 1)->assertJsonCount(10, 'props.tickets');
    get($base.'/support?open='.$old->id, $headers)->assertOk()->assertJsonPath('props.ticketState.page', 3)->assertSee('needle-in-old-reply');
    get($base.'/support?search=needle-in-old-reply', $headers)->assertOk()->assertJsonPath('props.ticketState.total', 1)->assertJsonPath('props.tickets.0.title', 'Old ticket');
    get($base.'/support?search=QA-SUPPORT-001&assigned=Mine', $headers)->assertOk()->assertJsonPath('props.ticketState.total', 1)->assertJsonPath('props.tickets.0.title', 'Old ticket');
    foreach (range(25, 499) as $i) {
        $ticket = Ticket::create(['organization_id' => $org->id, 'project_id' => $project, 'subject' => 'Recent '.$i, 'details' => str_repeat('Synthetic content ', 50), 'priority' => 3, 'status' => 'open']);
        TicketReply::create(['organization_id' => $org->id, 'ticket_id' => $ticket->id, 'author' => 'QA client', 'from_client' => true, 'body' => str_repeat('Synthetic reply ', 50)]);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $large = get($base.'/support', $headers)->assertOk()->assertJsonCount(10, 'props.tickets')->assertJsonPath('props.ticketState.total', 500);
    $largeCount = count(DB::getQueryLog());
    $largeBytes = strlen((string) $large->getContent());
    DB::disableQueryLog();
    expect($largeCount)->toBeLessThanOrEqual($smallCount + 2)->and($largeBytes)->toBeLessThan($smallBytes + 3000);
    $rows = $large->json('props.tickets');
    if (! is_array($rows)) {
        throw new RuntimeException('Expected inbox rows in the JSON response.');
    }
    $replyCount = 0;
    foreach ($rows as $row) {
        $replyCount += count($row['replies']);
    }
    expect($replyCount)->toBe(1);
    fwrite(STDOUT, "Support inbox 25/500: queries {$smallCount}/{$largeCount}, bytes {$smallBytes}/{$largeBytes}\n");
    $foreignOwner = User::factory()->create();
    $foreign = app(OrganizationProvisioning::class)->bootstrap($foreignOwner, 'Foreign budget', 'foreign-budget');
    $foreignMember = Membership::query()->where('organization_id', $foreign->id)->sole();
    actingAs($foreignOwner);
    post('/work/foreign-budget/sales/accounts', ['name' => 'Foreign Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $foreignAccount = array_key_first(app(ClientAccounts::class)->names($foreign->id));
    post('/work/foreign-budget/delivery/desk/projects', ['name' => 'Foreign project', 'account_id' => $foreignAccount, 'manager_id' => $foreignMember->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $foreignProject = app(ClientProjects::class)->projects($foreign->id)[0]->id;
    $foreignTicket = Ticket::create(['organization_id' => $foreign->id, 'project_id' => $foreignProject, 'subject' => 'Scoped sentinel ticket', 'details' => 'Other workspace detail', 'priority' => 3, 'status' => 'open']);
    TicketReply::create(['organization_id' => $foreign->id, 'ticket_id' => $foreignTicket->id, 'author' => 'QA', 'from_client' => true, 'body' => 'foreign-only-needle']);
    actingAs($owner);
    get($base.'/support?open='.$foreignTicket->id, $headers)->assertOk()->assertJsonPath('props.ticketState.total', 500)->assertDontSee('Scoped sentinel ticket');
    get($base.'/support?search=foreign-only-needle', $headers)->assertOk()->assertJsonPath('props.ticketState.total', 0)->assertJsonCount(0, 'props.tickets');
    get('/work/foreign-budget/support', $headers)->assertNotFound();
});
