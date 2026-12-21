<?php

namespace Modules\Communications\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Modules\Communications\Models\Notification;

final class MarkNotificationRead
{
    public function handle(Organization $organization, Membership $actor, Notification $notification): Notification
    {
        abort_unless(
            $notification->organization_id === $organization->id && $notification->member_id === $actor->id,
            403,
        );

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }
}
