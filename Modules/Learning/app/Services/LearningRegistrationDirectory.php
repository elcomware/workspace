<?php

namespace Modules\Learning\Services;

use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Learning\LearningRegistrationPortal;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;

final readonly class LearningRegistrationDirectory implements LearningRegistrationPortal
{
    public function __construct(private RequestLearningRegistration $registrations, private LearnerAccess $access, private PaidLearningSeats $paid, private AcceptedOrders $orders) {}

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
            $fingerprint = VerifiedEmailFingerprint::for($user->email);
            $hasSeat = DB::table('learning_paid_seats')->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->where(function ($q) use ($user, $fingerprint): void {
                $q->where('buyer_user_id', $user->id);
                if ($fingerprint !== null) {
                    $q->orWhere('participant_fingerprint', $fingerprint);
                }
            })->exists();
            if (! $hasSeat) {
                return null;
            }
        }

        $grant = $registration?->state === 'approved' ? LearningGrant::query()->where('organization_id', $offering->organization_id)->where('registration_id', $registration->id)->where('user_id', $user->id)->first() : null;
        $active = $grant === null ? null : $this->access->active($user, $grant->id);

        $policy = DB::table('learning_paid_policies')->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->first();

        return ['remainingSeats' => $offering->state === 'open' ? $this->paid->remainingSeats($offering) : null, 'lessonCount' => $offering->lesson_count, 'paid' => $policy === null ? null : ['offerCode' => $policy->offer_code, 'total' => (string) $policy->total, 'currency' => $policy->currency, 'minorUnits' => (int) $policy->minor_units, 'holdMinutes' => (int) $policy->hold_minutes, 'accessDays' => $policy->access_days === null ? null : (int) $policy->access_days], 'grantId' => $active?->id, 'title' => $offering->title, 'locale' => $offering->locale, 'mode' => $offering->mode, 'startsAt' => $offering->starts_at?->toIso8601String(), 'endsAt' => $offering->ends_at?->toIso8601String(), 'registrationState' => $registration?->state, 'key' => $offering->public_key];
    }

    public function reserve(User $user, string $key, string $orderReference, #[\SensitiveParameter] string $participantEmail): ?array
    {
        $offering = LearningOffering::query()->where('public_key', $key)->first();
        $order = $offering === null ? null : $this->orders->findByReference($offering->organization_id, $orderReference);

        return $order === null ? null : $this->paid->reserve($user, $key, $order->orderId, $participantEmail);
    }

    public function claim(User $user, string $key, string $reference, #[\SensitiveParameter] string $token): ?array
    {
        $offering = LearningOffering::query()->where('public_key', $key)->first();
        if ($offering === null || ! DB::table('learning_paid_seats')->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->where('reference', $reference)->exists()) {
            return null;
        }

        return $this->paid->claim($user, $reference, $token);
    }

    public function request(User $user, string $key): bool
    {
        $this->registrations->handle($user, $key);

        return true;
    }
}
