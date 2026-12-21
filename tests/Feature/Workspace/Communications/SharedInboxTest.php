<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

function inboxThread(int $orgId): Conversation
{
    $conversation = Conversation::create([
        'organization_id' => $orgId,
        'title' => 'School of the Coast',
        'contact_name' => 'Élodie M.',
        'channel' => 'email',
        'contact' => 'contact@example.org',
        'topic' => 'Brand & identity',
        'stage' => 'New',
        'summary' => 'A bilingual admissions pack.',
        'last_message_at' => now(),
    ]);
    ConversationMessage::create([
        'organization_id' => $orgId,
        'conversation_id' => $conversation->id,
        'direction' => 'client',
        'body' => 'We need a bilingual admissions pack.',
        'sent_at' => now()->subMinute(),
    ]);

    return $conversation;
}

it('lists conversations, replies as the team and clears unread messages', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Inbox Org', 'inbox-org');
    $conversation = inboxThread($org->id);

    $this->actingAs($owner)->get('/work/inbox-org/communications')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('communications/index')
            ->has('conversations', 1)
            ->where('conversations.0.messages.0.read', false)
            ->where('workspace.unread', 1));

    $this->actingAs($owner)
        ->post("/work/inbox-org/communications/conversations/{$conversation->id}/messages", ['body' => 'Thanks, we will call you.'])
        ->assertRedirect();

    expect(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(2)
        ->and(ConversationMessage::query()->where('direction', 'client')->whereNull('read_at')->count())->toBe(0)
        ->and(ConversationMessage::query()->where('direction', 'team')->value('author_id'))
        ->toBe(Membership::query()->where('organization_id', $org->id)->value('id'));
});

it('adds client preview replies unread and marks a conversation read', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Preview Org', 'preview-org');
    $conversation = inboxThread($org->id);

    $this->actingAs($owner)
        ->post("/work/preview-org/communications/conversations/{$conversation->id}/messages", ['body' => 'Any news?', 'direction' => 'client'])
        ->assertRedirect();
    expect(ConversationMessage::query()->where('direction', 'client')->whereNull('read_at')->count())->toBe(2);

    $this->actingAs($owner)->post("/work/preview-org/communications/conversations/{$conversation->id}/read")->assertRedirect();
    expect(ConversationMessage::query()->whereNull('read_at')->count())->toBe(0);
});

it('rejects invalid replies and other organisations', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Valid Org', 'valid-org');
    $conversation = inboxThread($org->id);

    $this->actingAs($owner)
        ->post("/work/valid-org/communications/conversations/{$conversation->id}/messages", ['body' => '', 'direction' => 'robot'])
        ->assertSessionHasErrors(['body', 'direction']);

    $other = User::factory()->create();
    app(BootstrapOrganization::class)->handle($other, 'Other Org', 'other-org');
    $this->actingAs($other)
        ->post("/work/other-org/communications/conversations/{$conversation->id}/messages", ['body' => 'Hello'])
        ->assertNotFound();
    $this->actingAs($other)->post("/work/valid-org/communications/conversations/{$conversation->id}/read")->assertNotFound();
});
