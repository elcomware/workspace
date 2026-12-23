<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

/** Owner-only projection. No provider identity, credentials, capability, or destination ID leaves the service. */
final class PersonalCalendarConnectionStatus
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly PersonalCalendarActivation $activation,
        private readonly PersonalGoogleCalendarOAuth $oauth,
    ) {}

    /** @return array{provider:string,state:string,calendar:string,generation:int|null,canDisconnect:bool} */
    public function read(Organization $organization, User $actor): array
    {
        $fresh = User::query()->find($actor->id);
        $member = $fresh instanceof User && $fresh->hasVerifiedEmail() ? $this->access->activeMembership($fresh, $organization) : null;
        abort_if($member === null, 404);
        // Do not select or decrypt access/refresh/verifier, or select provider email.
        $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)
            ->select(['id', 'generation', 'grant_generation', 'subject', 'grant_client_binding', 'state_digest', 'attempt_expires_at', 'access_expires_at'])
            ->selectRaw('CASE WHEN refresh_token IS NOT NULL THEN 1 ELSE 0 END AS has_refresh')->selectRaw('CASE WHEN access_token IS NOT NULL AND refresh_token IS NOT NULL THEN 1 ELSE 0 END AS has_credentials')->selectRaw('CASE WHEN access_token IS NOT NULL OR refresh_token IS NOT NULL OR verifier IS NOT NULL THEN 1 ELSE 0 END AS has_any_credential')->first();
        $canDisconnect = $connection !== null && ($connection->subject !== null || $connection->state_digest !== null || (int) $connection->getAttribute('has_any_credential') === 1);
        $provision = $connection === null ? null : PersonalCalendarProvision::query()->where('organization_id', $organization->id)->where('connection_id', $connection->id)
            ->first(['generation', 'client_binding', 'subject_fingerprint', 'state', 'attempt_digest', 'sending_at', 'dispatched_at', 'finished_at', 'provider_calendar_id']);
        // A calendar may already exist after a claimed attempt. Losing authorization
        // or switching the feature off must not make a past uncertain creation look new.
        $unavailableCalendar = $provision !== null && ($provision->attempt_digest !== null || $provision->sending_at !== null || $provision->dispatched_at !== null
            || $provision->provider_calendar_id !== null || ($provision->state === 'ready' && $provision->finished_at !== null) || in_array($provision->state, ['sending', 'confirmed', 'needs_review'], true)) ? 'review_needed' : 'not_available';
        if (! $this->activation->enabled()) {
            return $this->projection('disabled', $unavailableCalendar, canDisconnect: $canDisconnect);
        }
        $binding = $this->oauth->clientBinding();
        if ($binding === null) {
            return $this->projection('not_configured', $unavailableCalendar, canDisconnect: $canDisconnect);
        }
        if ($connection === null) {
            return $this->projection('disconnected');
        }
        if ($connection->state_digest !== null && $connection->attempt_expires_at?->isFuture() === true) {
            return $this->projection('connecting', $unavailableCalendar, canDisconnect: true);
        }
        if ($connection->subject === null) {
            return $this->projection('disconnected', $unavailableCalendar, canDisconnect: $canDisconnect);
        }
        if ($connection->state_digest !== null || $connection->generation <= 0
            || (int) $connection->getAttribute('has_refresh') !== 1 || $connection->subject === ''
            || $connection->generation !== $connection->grant_generation || $connection->grant_client_binding !== $binding) {
            return $this->projection('reauthorization_required', $unavailableCalendar, canDisconnect: true);
        }
        $calendar = 'not_created';
        $key = config('app.key');
        if ($provision !== null) {
            $calendar = 'review_needed';
            $exact = is_string($key) && $key !== '' && $provision->generation === $connection->generation
                && $provision->client_binding === $binding
                && hash_equals($provision->subject_fingerprint, hash_hmac('sha256', "pcal-provision-subject:v1\0".$connection->subject, $key));
            if ($exact) {
                $calendar = match (true) {
                    $provision->state === 'confirmed' && is_string($provision->provider_calendar_id)
                        && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $provision->provider_calendar_id) === 1 => 'ready',
                    $provision->isUnusedReady() => 'setup_pending',
                    $provision->state === 'sending' && $provision->attempt_digest !== null && $provision->finished_at === null
                        && $provision->provider_calendar_id === null && $provision->sending_at?->addSeconds(60)->isFuture() === true => 'creating',
                    default => 'review_needed',
                };
            }
        }

        // A confirmed destination is refreshable by the event worker; creating one is not.
        if ($calendar !== 'ready' && ((int) $connection->getAttribute('has_credentials') !== 1
            || $connection->access_expires_at?->gt(now()->addSeconds(30)) !== true)) {
            return $this->projection('reauthorization_required', $unavailableCalendar, canDisconnect: true);
        }

        return $this->projection('connected', $calendar, $connection->generation, true);
    }

    /** @return array{provider:string,state:string,calendar:string,generation:int|null,canDisconnect:bool} */
    private function projection(string $state, string $calendar = 'not_available', ?int $generation = null, bool $canDisconnect = false): array
    {
        return ['provider' => 'google_calendar', 'state' => $state, 'calendar' => $calendar, 'generation' => $generation, 'canDisconnect' => $canDisconnect];
    }
}
