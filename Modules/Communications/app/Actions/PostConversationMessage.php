<?php

namespace Modules\Communications\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

/**
 * Adds a message to a shared-inbox conversation. A team reply marks the
 * contact's earlier messages read; a client message (client preview) stays unread.
 */
final class PostConversationMessage
{
    public function handle(Organization $organization, Membership $actor, Conversation $conversation, string $direction, string $body): ConversationMessage
    {
        abort_unless($conversation->organization_id === $organization->id, 404);

        return DB::transaction(function () use ($organization, $actor, $conversation, $direction, $body): ConversationMessage {
            $now = now();
            if ($direction === 'team') {
                $conversation->messages()
                    ->where('direction', 'client')
                    ->whereNull('read_at')
                    ->update(['read_at' => $now]);
            }

            $message = ConversationMessage::create([
                'organization_id' => $organization->id,
                'conversation_id' => $conversation->id,
                'direction' => $direction,
                'body' => trim($body),
                'author_id' => $direction === 'team' ? $actor->id : null,
                'sent_at' => $now,
                'read_at' => $direction === 'team' ? $now : null,
            ]);

            $conversation->forceFill(['last_message_at' => $now])->save();

            return $message;
        });
    }
}
