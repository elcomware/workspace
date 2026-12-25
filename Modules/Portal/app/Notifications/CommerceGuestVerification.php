<?php

namespace Modules\Portal\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Portal\Services\CommerceGuestChallenges;

/** Internal encrypted delivery only. No sign-in link, User verification or purchase authority. */
final class CommerceGuestVerification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly int $organizationId, public readonly string $challengeId, #[\SensitiveParameter] private readonly string $token)
    {
        $this->onQueue('mail')->afterCommit();
    }

    /** @return array{0:'mail'} */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || ! $notifiable instanceof AnonymousNotifiable) {
            return false;
        }
        $destination = $notifiable->routeNotificationFor('mail');

        return is_string($destination) && app(CommerceGuestChallenges::class)->deliverable($this->organizationId, $this->challengeId, $destination, $this->token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The public verification route is intentionally not implemented yet. Never create a bearer URL.
        return (new MailMessage)->subject(__('commerce-guest.subject'))->line(__('commerce-guest.explanation'))->line($this->challengeId.'.'.$this->token)->line(__('commerce-guest.security'));
    }

    /** Internal delivery witness, never a route or response. */
    public function proofToken(): string
    {
        return $this->token;
    }

    /** @return array{challengeId:string} */
    public function __debugInfo(): array
    {
        return ['challengeId' => $this->challengeId];
    }
}
