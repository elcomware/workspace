<?php

namespace Modules\Communications\Services;

use App\Contracts\Access\MemberDirectory;
use App\Models\Organization;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

/** Shared-inbox conversations for the Inbox screen. */
final class SharedInboxData
{
    public function __construct(private readonly MemberDirectory $directory) {}

    /** @return list<array<string, mixed>> */
    public function conversations(Organization $organization): array
    {
        $names = $this->directory->displayNames($organization->id);
        $out = [];

        $conversations = Conversation::query()
            ->where('organization_id', $organization->id)
            ->with(['messages' => fn ($q) => $q->orderBy('sent_at')->orderBy('id')])
            ->get();

        foreach ($conversations as $c) {
            $messages = [];
            foreach ($c->messages as $m) {
                /** @var ConversationMessage $m */
                $messages[] = [
                    'id' => $m->id,
                    'direction' => $m->direction,
                    'body' => $m->body,
                    'sent_at' => $m->sent_at->toIso8601String(),
                    'read' => $m->read_at !== null,
                ];
            }

            $out[] = [
                'id' => $c->id,
                'title' => $c->title,
                'contact_name' => $c->contact_name,
                'channel' => $c->channel,
                'contact' => $c->contact,
                'topic' => $c->topic,
                'stage' => $c->stage,
                'summary' => $c->summary,
                'next_action' => $c->next_action,
                'owner' => $c->owner_id !== null ? ($names[$c->owner_id] ?? null) : null,
                'created_at' => $c->created_at->toIso8601String(),
                'messages' => $messages,
            ];
        }

        return $out;
    }
}
