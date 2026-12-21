<?php

namespace Modules\Communications\Actions;

use App\Models\Organization;
use Modules\Communications\Models\Conversation;

final class MarkConversationRead
{
    public function handle(Organization $organization, Conversation $conversation): int
    {
        abort_unless($conversation->organization_id === $organization->id, 404);

        return $conversation->messages()
            ->where('direction', 'client')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
