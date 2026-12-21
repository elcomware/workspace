<?php

namespace Modules\Communications\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Documents\DocumentRevisions;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Communications\Models\MailQueueItem;

final class QueueDocumentMail
{
    public function __construct(private readonly AuditTrail $audit, private readonly DocumentRevisions $revisions) {}

    /** @param array{version_id: int, recipient: string, send_after: string|null} $data */
    public function handle(Organization $organization, Membership $actor, array $data): MailQueueItem
    {
        if (! $this->revisions->exists($organization->id, $data['version_id'])) {
            throw ValidationException::withMessages(['version_id' => 'Selected document version does not belong to this organisation.']);
        }

        $sendAfter = $data['send_after'] !== null && trim($data['send_after']) !== ''
            ? Carbon::parse($data['send_after'])
            : now();

        return DB::transaction(function () use ($organization, $actor, $data, $sendAfter): MailQueueItem {
            $item = MailQueueItem::create([
                'organization_id' => $organization->id,
                'version_id' => $data['version_id'],
                'recipient' => strtolower(trim($data['recipient'])),
                'sender_id' => $actor->id,
                'send_after' => $sendAfter,
                'sent_at' => null,
                'status' => 'queued',
                'provider_ref' => null,
            ]);

            $this->audit->record($organization, $actor, 'communications.mail.queued', 'mail_queue', $item->id, [
                'version_id' => $item->version_id,
                'recipient' => $item->recipient,
            ]);

            return $item;
        });
    }
}
