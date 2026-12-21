<?php

namespace Modules\Support\Actions;

use App\Contracts\Media\MediaAssets;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Support\Models\Message;
use Modules\Support\Models\Thread;

final class PostMessage
{
    /** @param array{body: string, attachment_id?: int|null} $data */
    public function handle(
        Organization $organization,
        User $sender,
        Thread $thread,
        array $data,
        bool $isClientActor = false,
    ): Message {
        if ($thread->organization_id !== $organization->id) {
            abort(404);
        }

        if ($isClientActor && $thread->visibility !== 'client') {
            abort(403, 'Clients cannot post to internal threads.');
        }

        $attachmentId = $data['attachment_id'] ?? null;
        if ($attachmentId !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $attachmentId)) {
            throw ValidationException::withMessages(['attachment_id' => 'Selected attachment does not belong to this organisation.']);
        }

        return DB::transaction(fn (): Message => Message::create([
            'organization_id' => $organization->id,
            'thread_id' => $thread->id,
            'sender_id' => $sender->id,
            'body' => trim($data['body']),
            'sent_at' => now(),
            'attachment_id' => $attachmentId,
        ]));
    }
}
