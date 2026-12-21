<?php

namespace Modules\Portal\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SpaceInvitation extends Notification
{
    public function __construct(private readonly string $organization) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your client space is ready')->line($this->organization.' has invited you to follow a project. Sign in with this email address to read updates and contact the team.')->action('Open client space', url('/portal'));
    }
}
