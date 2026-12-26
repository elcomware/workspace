<?php

namespace Modules\Learning\Notifications;

use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Learning\Models\LearningRegistration;

final class LearningRegistrationUpdate extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        private readonly int $registrationId,
        private readonly int $organizationId,
        private readonly int $userId,
        private readonly string $state,
        private readonly string $fingerprint,
        private readonly int $verifiedAt,
        private readonly string $language,
        private readonly string $offeringKey,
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
        if (! config('learning.registration_notifications_enabled') || $channel !== 'mail' || ! $notifiable instanceof User || $notifiable->id !== $this->userId) {
            return false;
        }

        $current = User::query()->whereKey($this->userId)->whereNotNull('email_verified_at')->first();
        if ($current === null || $current->email_verified_at?->getTimestamp() !== $this->verifiedAt
            || VerifiedEmailFingerprint::for($current->email) !== $this->fingerprint
            || VerifiedEmailFingerprint::for($notifiable->email) !== $this->fingerprint) {
            return false;
        }

        return LearningRegistration::query()->whereKey($this->registrationId)
            ->where('organization_id', $this->organizationId)
            ->where('user_id', $this->userId)->where('state', $this->state)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('learning-registration-mail.'.$this->state.'.subject', [], $this->language))
            ->line(__('learning-registration-mail.'.$this->state.'.body', [], $this->language))
            ->action(__('learning-registration-mail.open', [], $this->language), route('portal.learning.registration.show', ['key' => $this->offeringKey]));
    }
}
