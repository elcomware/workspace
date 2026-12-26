<?php

namespace Modules\Access\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Modules\Access\Models\Invitation;
use Modules\Access\Services\InvitationAuthority;

final class StaffInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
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

    /** @return array{0: 'mail'} */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || ! $notifiable instanceof User) {
            return false;
        }

        $invite = Invitation::query()->with('inviter')->whereKey($this->invitationId)
            ->where('email', Str::lower(trim($notifiable->email)))
            ->matchingToken(hash('sha256', $this->token))
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->first();

        return $invite !== null
            && app(InvitationAuthority::class)->permits($invite->inviter, $invite->organization_id, $invite->role_id, $invite->team_id);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your staff invitation'))
            ->line(__(':organisation has invited you to join their workspace.', ['organisation' => $this->organizationName]))
            ->line(__('Sign in with the email address that received this invitation. If you do not have a password, use the password reset option on the sign-in page and verify your email.'))
            ->action(__('Open staff invitation'), route('access.invitations.show', ['token' => $this->token]));
    }
}
