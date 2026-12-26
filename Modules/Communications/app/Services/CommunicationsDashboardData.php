<?php

namespace Modules\Communications\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Communications\Models\MailQueueItem;
use Modules\Communications\Models\Notification;

final class CommunicationsDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly SharedInboxData $inbox,
    ) {}

    /**
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    public function forOrganization(Organization $organization, Membership $membership, array $permissions, string $view): array
    {
        $canViewConversations = $this->access->allowsPermissionCodes($permissions, 'communications.conversations.view');
        $canViewMail = $this->access->allowsPermissionCodes($permissions, 'communications.mail.view');
        $mailCounts = $canViewMail ? MailQueueItem::query()
            ->where('organization_id', $organization->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status') : collect();

        $notifications = Notification::query()
            ->where('organization_id', $organization->id)
            ->where('member_id', $membership->id)
            ->orderByDesc('id')
            ->get();

        $canManage = in_array('communications.manage', $permissions, true) || in_array('access.manage', $permissions, true);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'conversations' => $canViewConversations && $view !== 'queue' ? $this->inbox->conversations($organization) : [],
            'notifications' => $notifications->map(static fn (Notification $n): array => [
                'id' => $n->id,
                'title' => $n->title,
                'body' => $n->body,
                'link' => $n->link,
                'read_at' => $n->read_at?->toIso8601String(),
            ])->values()->all(),
            'stats' => [
                'queued' => (int) ($mailCounts['queued'] ?? 0),
                'sent' => (int) ($mailCounts['sent'] ?? 0),
                'unread_notifications' => $notifications->whereNull('read_at')->count(),
                'total_notifications' => $notifications->count(),
            ],
            'canManage' => $canManage,
            'currentMemberId' => $membership->id,
        ];
    }
}
