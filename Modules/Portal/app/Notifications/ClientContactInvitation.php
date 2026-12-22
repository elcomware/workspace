<?php

namespace Modules\Portal\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Portal\Models\PortalInvitation;
use Modules\Portal\Services\PortalInvitations;

final class ClientContactInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly int $invitationId,
        private readonly string $organizationName,
        private readonly string $token,
    ) {
        $this->onQueue('mail')->afterCommit();
    }

    /** @return array{0:'mail'} */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || ! $notifiable instanceof User) {
            return false;
        }

        $invite = PortalInvitation::query()->whereKey($this->invitationId)->where('token_hash', hash('sha256', $this->token))->first();

        return $invite !== null && app(PortalInvitations::class)->deliverableProject($invite, $notifiable) !== null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your client space invitation'))
            ->line(__(':organisation has invited you to a client space.', ['organisation' => $this->organizationName]))
            ->line(__('Sign in with the email address that received this invitation. If you do not have a password, use the password reset option on the sign-in page and verify your email.'))
            ->action(__('Open client invitation'), route('portal.invitation.link', ['token' => $this->token]));
    }
}
