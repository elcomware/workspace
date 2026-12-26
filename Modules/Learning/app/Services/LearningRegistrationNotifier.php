<?php

namespace Modules\Learning\Services;

use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Models\User;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;
use Modules\Learning\Notifications\LearningRegistrationUpdate;

final class LearningRegistrationNotifier
{
    public function notify(LearningRegistration $registration): void
    {
        if (! config('learning.registration_notifications_enabled') || ! in_array($registration->state, ['requested', 'approved', 'rejected'], true)) {
            return;
        }

        $user = User::query()->whereKey($registration->user_id)->whereNotNull('email_verified_at')->first();
        $fingerprint = $user === null ? null : VerifiedEmailFingerprint::for($user->email);
        if ($user === null || $user->email_verified_at === null || $fingerprint === null) {
            return;
        }

        $offering = LearningOffering::query()->whereKey($registration->offering_id)->where('organization_id', $registration->organization_id)->first();
        if ($offering === null) {
            return;
        }

        $language = str_starts_with($user->locale, 'fr') ? 'fr' : 'en';
        $user->notify((new LearningRegistrationUpdate($registration->id, $registration->organization_id, $user->id, $registration->state, $fingerprint, $user->email_verified_at->getTimestamp(), $language, $offering->public_key))->locale($language));
    }
}
