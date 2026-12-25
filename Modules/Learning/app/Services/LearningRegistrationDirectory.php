<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\LearningRegistrationPortal;
use App\Models\User;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;

final readonly class LearningRegistrationDirectory implements LearningRegistrationPortal
{
    public function __construct(private RequestLearningRegistration $registrations, private LearnerAccess $access) {}

    public function offering(User $user, string $key): ?array
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }
        $offering = LearningOffering::query()->where('public_key', $key)->where('state', '!=', 'draft')->first();
        if ($offering === null) {
            return null;
        }
        $registration = LearningRegistration::query()->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->where('user_id', $user->id)->first();
        if ($registration === null && ($offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now()))) {
            return null;
        }

        $grant = $registration?->state === 'approved' ? LearningGrant::query()->where('organization_id', $offering->organization_id)->where('registration_id', $registration->id)->where('user_id', $user->id)->first() : null;
        $active = $grant === null ? null : $this->access->active($user, $grant->id);

        return ['grantId' => $active?->id, 'title' => $offering->title, 'locale' => $offering->locale, 'mode' => $offering->mode, 'startsAt' => $offering->starts_at?->toIso8601String(), 'endsAt' => $offering->ends_at?->toIso8601String(), 'registrationState' => $registration?->state, 'key' => $offering->public_key];
    }

    public function request(User $user, string $key): bool
    {
        $this->registrations->handle($user, $key);

        return true;
    }
}
