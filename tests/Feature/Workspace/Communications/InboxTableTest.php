<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

function makeThread(int $orgId, string $title, string $channel, bool $unread): Conversation
{
    $conversation = Conversation::create([
        'organization_id' => $orgId,
        'title' => $title,
        'contact_name' => $title.' Contact',
        'channel' => $channel,
        'contact' => strtolower(str_replace(' ', '', $title)).'@example.test',
        'topic' => 'Advisory',
        'stage' => 'Open',
        'summary' => 'Discussion for '.$title,
        'last_message_at' => now(),
    ]);

    ConversationMessage::create([
        'organization_id' => $orgId,
        'conversation_id' => $conversation->id,
        'direction' => 'client',
        'body' => 'Hello from '.$title,
        'sent_at' => now()->subMinute(),
        'read_at' => $unread ? null : now(),
    ]);

    return $conversation;
}

it('filters, sorts, paginates threads server-side and marks selected threads read', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Table Org', 'table-org');

    $t1 = makeThread($org->id, 'Alpha Project', 'email', true);
    $t2 = makeThread($org->id, 'Beta Studio', 'whatsapp', true);
    makeThread($org->id, 'Gamma School', 'email', false);

    $this->actingAs($owner)
        ->get('/work/table-org/communications?view=threads&filters[channel][]=email&filters[read_state][]=Unread&sort=title&dir=asc&per_page=5')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('communications/index')
            ->where('view', 'threads')
            ->where('threadTable.serverState.total', 1)
            ->where('threadTable.rows.0.id', $t1->id));

    $this->actingAs($owner)
        ->get('/work/table-org/communications?view=threads&search=Beta')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('threadTable.serverState.total', 1)
            ->where('threadTable.rows.0.id', $t2->id));

    $this->actingAs($owner)
        ->post('/work/table-org/communications/conversations/bulk-read', [
            'ids' => [$t1->id, $t2->id],
        ])
        ->assertRedirect();

    expect(ConversationMessage::query()->where('organization_id', $org->id)->whereNull('read_at')->count())->toBe(0);
});

it('serves server-mode mail queue table props', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Queue Org', 'queue-org');

    $this->actingAs($owner)
        ->get('/work/queue-org/communications?view=queue&page=1&per_page=10')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('communications/index')
            ->where('view', 'queue')
            ->where('mailQueueTable.serverState.perPage', 10)
            ->has('mailQueueTable.rows'));
});
