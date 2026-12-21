<?php

namespace Modules\Communications\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Documents\DocumentRevision;
use App\Contracts\Documents\DocumentRevisions;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Communications\Models\MailQueueItem;
use Modules\Communications\Models\Notification;

final class CommunicationsDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MemberDirectory $directory,
        private readonly DocumentRevisions $revisions,
        private readonly SharedInboxData $inbox,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $members = [];
        foreach ($this->directory->displayNames($organization->id) as $id => $name) {
            $members[] = ['id' => $id, 'name' => $name];
        }

        $mail = MailQueueItem::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('id')
            ->get();

        $mailed = $this->revisions->find($organization->id, array_values(array_unique($mail->pluck('version_id')->map(static fn ($id): int => (int) $id)->all())));

        $notifications = Notification::query()
            ->where('organization_id', $organization->id)
            ->where('member_id', $membership->id)
            ->orderByDesc('id')
            ->get();

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('communications.manage', $permissions, true) || in_array('access.manage', $permissions, true);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'conversations' => $this->inbox->conversations($organization),
            'mailQueue' => $mail->map(static fn (MailQueueItem $item): array => [
                'id' => $item->id,
                'document_title' => ($mailed[$item->version_id] ?? null)->title ?? 'Document',
                'revision' => ($mailed[$item->version_id] ?? null)->revision ?? 0,
                'recipient' => $item->recipient,
                'status' => $item->status,
                'provider_ref' => $item->provider_ref,
                'send_after' => $item->send_after->toIso8601String(),
                'sent_at' => $item->sent_at?->toIso8601String(),
            ])->values()->all(),
            'notifications' => $notifications->map(static fn (Notification $n): array => [
                'id' => $n->id,
                'title' => $n->title,
                'body' => $n->body,
                'link' => $n->link,
                'read_at' => $n->read_at?->toIso8601String(),
            ])->values()->all(),
            'versions' => array_map(static fn (DocumentRevision $v): array => [
                'id' => $v->id,
                'label' => $v->title.' · rev '.$v->revision,
            ], $this->revisions->recent($organization->id)),
            'members' => $members,
            'stats' => [
                'queued' => $mail->where('status', 'queued')->count(),
                'sent' => $mail->where('status', 'sent')->count(),
                'unread_notifications' => $notifications->whereNull('read_at')->count(),
                'total_notifications' => $notifications->count(),
            ],
            'canManage' => $canManage,
            'currentMemberId' => $membership->id,
        ];
    }
}
