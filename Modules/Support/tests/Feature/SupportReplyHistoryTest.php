<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Support\Models\Ticket;
use Modules\Support\Models\TicketReply;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('keeps selected staff history bounded with exact chronological cursor pages', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'History budget', 'history-budget');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($owner);
    $base = '/work/history-budget';
    post($base.'/sales/accounts', ['name' => 'History Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'History project', 'account_id' => $account, 'manager_id' => $member->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $project = app(ClientProjects::class)->projects($org->id)[0]->id;
    $ticket = Ticket::create(['organization_id' => $org->id, 'project_id' => $project, 'subject' => 'History', 'details' => 'Original request', 'priority' => 2, 'status' => 'open']);
    $other = Ticket::create(['organization_id' => $org->id, 'project_id' => $project, 'subject' => 'Other', 'details' => 'Other thread', 'priority' => 2, 'status' => 'resolved']);
    $foreignCursor = TicketReply::create(['organization_id' => $org->id, 'ticket_id' => $other->id, 'author' => 'QA', 'body' => 'other-thread']);
    $make = function (int $i) use ($ticket, $org): void {
        $reply = new TicketReply(['organization_id' => $org->id, 'ticket_id' => $ticket->id, 'author' => 'QA', 'from_client' => $i === 1, 'internal' => $i > 2, 'body' => sprintf('Reply-%04d', $i).' '.str_repeat('x', 300)]);
        $reply->created_at = Carbon::parse($i === 500 ? '2026-01-01 00:00:00' : '2026-02-01 00:00:00');
        $reply->save();
    };
    foreach (range(1, 25) as $i) {
        $make($i);
    }
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'support/index', 'X-Inertia-Partial-Data' => 'tickets,ticketState'];
    $url = $base.'/support?open='.$ticket->id;
    DB::enableQueryLog();
    DB::flushQueryLog();
    $small = get($url, $headers)->assertOk()->assertJsonCount(25, 'props.tickets.0.replies')->assertJsonPath('props.tickets.0.olderBefore', null);
    $smallQueries = count(DB::getQueryLog());
    DB::disableQueryLog();
    foreach (range(26, 500) as $i) {
        $make($i);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $large = get($url, $headers)->assertOk()->assertJsonCount(25, 'props.tickets.0.replies')->assertDontSee('Reply-0001')->assertJsonPath('props.tickets.0.lastPublicAt', '2026-02-01T00:00:00+00:00')->assertJsonPath('props.tickets.0.lastPublicFromClient', false);
    $largeQueries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($largeQueries)->toBeLessThanOrEqual($smallQueries + 1)->and(strlen((string) $large->getContent()))->toBeLessThan(strlen((string) $small->getContent()) + 500);
    $seen = array_column($large->json('props.tickets.0.replies'), 'id');
    expect($large->json('props.tickets.0.replies.0.internal'))->toBeTrue();
    $cursor = $large->json('props.tickets.0.olderBefore');
    $api = $base.'/support/tickets/'.$ticket->id.'/reply-history?before=';
    while ($cursor !== null) {
        $older = get($api.$cursor)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $seen = [...array_column($older->json('replies'), 'id'), ...$seen];
        $cursor = $older->json('olderBefore');
    }
    $expected = TicketReply::where('ticket_id', $ticket->id)->orderBy('created_at')->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();
    expect($seen)->toBe($expected)->and(count($seen))->toBe(500);
    get($api.$foreignCursor->id)->assertNotFound();
    get($api.'9223372036854775808')->assertUnprocessable();
    get($api.'invalid')->assertUnprocessable();
    get($base.'/support/tickets/9223372036854775808/reply-history?before='.$seen[30])->assertNotFound();
    $reader = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $reader->id, 'status' => 'active']);
    actingAs($reader);
    get($api.$seen[30])->assertOk()->assertJsonCount(25, 'replies');
    actingAs(User::factory()->create());
    get($api.$seen[30])->assertNotFound();
    actingAs($owner);
    expect(DB::table('ticket_reads')->where('ticket_id', $ticket->id)->count())->toBe(0);
    fwrite(STDOUT, 'Support reply history 25/500: queries '.$smallQueries.'/'.$largeQueries.', bytes '.strlen((string) $small->getContent()).'/'.strlen((string) $large->getContent())."\n");
});
