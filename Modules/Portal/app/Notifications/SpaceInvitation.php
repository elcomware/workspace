<?php

namespace Modules\Portal\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Portal\Models\PortalAccess;

final class SpaceInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly int $grantId,
        private readonly int $organizationId,
        private readonly string $organization,
    ) {
        $this->onQueue('mail')->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || ! $notifiable instanceof User) {
            return false;
        }

        return PortalAccess::query()
            ->whereKey($this->grantId)
            ->where('organization_id', $this->organizationId)
            ->where('user_id', $notifiable->id)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your client space is ready')->line($this->organization.' has invited you to follow a project. Sign in with this email address to read updates and contact the team.')->action('Open client space', url('/portal'));
    }
}
