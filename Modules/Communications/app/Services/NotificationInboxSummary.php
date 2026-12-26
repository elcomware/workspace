<?php

namespace Modules\Communications\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Communications\InboxSummary;
use App\Models\Membership;
use Modules\Communications\Models\ConversationMessage;

/**
 * Inbox badge: unread messages from contacts in the shared inbox of an
 * organisation the user belongs to.
 */
final class NotificationInboxSummary implements InboxSummary
{
    public function __construct(private readonly AccessControl $access) {}

    /** @param list<string> $permissions */
    public function unreadCount(Membership $member, array $permissions): int
    {
        if ($member->status !== 'active' || ! $this->access->allowsPermissionCodes($permissions, 'communications.conversations.view')) {
            return 0;
        }

        return ConversationMessage::query()
            ->where('organization_id', $member->organization_id)
            ->where('direction', 'client')
            ->whereNull('read_at')
            ->count();
    }
}
