<?php

namespace Modules\Communications\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Communications\Models\MailQueueItem;

final class MarkMailSent
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, MailQueueItem $item, ?string $providerRef): MailQueueItem
    {
        return DB::transaction(function () use ($organization, $actor, $item, $providerRef): MailQueueItem {
            $locked = MailQueueItem::query()
                ->where('organization_id', $organization->id)
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'status' => 'sent',
                'sent_at' => $locked->sent_at ?? now(),
                'provider_ref' => $providerRef !== null && trim($providerRef) !== '' ? trim($providerRef) : $locked->provider_ref,
            ])->save();

            $this->audit->record($organization, $actor, 'communications.mail.sent', 'mail_queue', $locked->id, [
                'provider_ref' => $locked->provider_ref,
            ]);

            return $locked;
        });
    }
}
