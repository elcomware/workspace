<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

/** Per-member OAuth grant, not a Workspace sign-in mechanism or an organisation Drive connection. */
final class PersonalGoogleCalendarConnections
{
    public function __construct(private readonly AccessControl $access, private readonly PersonalGoogleCalendarOAuth $oauth) {}

    /** @return array{provider:string,state:string,displayName:string|null,lastVerifiedAt:string|null} */
    public function status(Organization $organization, User $user): array
    {
        $member = $this->current($organization, $user);
        abort_if($member === null, 403);
        $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)->first(['subject', 'account_email', 'access_expires_at', 'verified_at']);
        $state = ! $this->oauth->configured() ? 'not_configured' : ($connection?->subject === null ? 'disconnected' : ($connection->access_expires_at?->isFuture() === true ? 'connected' : 'reauthorization_required'));

        return ['provider' => 'google_calendar', 'state' => $state, 'displayName' => $connection?->account_email, 'lastVerifiedAt' => $connection?->verified_at?->toIso8601String()];
    }

    public function start(Organization $organization, User $user, #[\SensitiveParameter] string $session): string
    {
        abort_unless($this->oauth->configured(), 409);
        abort_if($session === '' || strlen($session) > 1024, 404);

        return DB::transaction(function () use ($organization, $user, $session): string {
            $member = $this->current($organization, $user);
            abort_if($member === null, 403);
            $connection = $this->locked($organization, $member);
            abort_unless($this->current($organization, $user)?->id === $member->id, 403);
            $state = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            $connection->update(['generation' => $connection->generation + 1, 'state_digest' => hash('sha256', $state), 'session_digest' => hash('sha256', $session), 'verifier' => $verifier, 'attempt_expires_at' => now()->addMinutes(10)]);

            return $this->oauth->authorizationUrl($state, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        }, 3);
    }

    public function complete(Organization $organization, User $user, #[\SensitiveParameter] string $session, #[\SensitiveParameter] string $state, #[\SensitiveParameter] ?string $code, ?string $issuer): bool
    {
        abort_unless($this->oauth->configured() && preg_match('/\A[a-f0-9]{64}\z/', $state) === 1 && strlen($session) <= 1024, 404);
        abort_if($issuer !== null && $issuer !== PersonalGoogleCalendarOAuth::ISSUER, 404);
        abort_if($code !== null && preg_match('/\A[!-~]{1,4096}\z/', $code) !== 1, 404);
        $claimed = DB::transaction(function () use ($organization, $user, $session, $state): array {
            $member = $this->current($organization, $user);
            abort_if($member === null, 404);
            $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)->lockForUpdate()->first();
            abort_unless($connection instanceof PersonalGoogleCalendarConnection && $connection->state_digest !== null && $connection->session_digest !== null && $connection->verifier !== null
                && $connection->attempt_expires_at?->isFuture() === true
                && hash_equals($connection->state_digest, hash('sha256', $state))
                && hash_equals($connection->session_digest, hash('sha256', $session))
                && $this->current($organization, $user)?->id === $member->id, 404);
            $verifier = $connection->verifier;
            $connection->update(['state_digest' => null, 'session_digest' => null, 'verifier' => null, 'attempt_expires_at' => null]);

            return ['member' => $member->id, 'generation' => $connection->generation, 'verifier' => $verifier];
        }, 3);
        if ($code === null) {
            return false;
        }

        // Direct backchannel grant exchange, verified provider userinfo. No ID token
        // is interpreted and no external provider can log a member into Workspace.
        $grant = $this->oauth->exchange($code, $claimed['verifier']);
        $identity = $grant !== null ? $this->oauth->identify($grant) : null;
        if ($grant === null || $identity === null) {
            return false;
        }

        return DB::transaction(function () use ($organization, $user, $claimed, $grant, $identity): bool {
            $member = $this->current($organization, $user);
            abort_unless($member?->id === $claimed['member'], 404);
            $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $claimed['member'])->lockForUpdate()->first();
            abort_unless($connection instanceof PersonalGoogleCalendarConnection && $connection->generation === $claimed['generation'] && $this->current($organization, $user)?->id === $claimed['member'], 404);
            $refresh = $grant->refreshToken ?? ($connection->subject === $identity['subject'] ? $connection->refresh_token : null);
            if ($refresh === null) {
                return false;
            }
            $connection->update(['generation' => $connection->generation + 1, 'subject' => $identity['subject'], 'account_email' => $identity['email'], 'access_token' => $grant->accessToken, 'refresh_token' => $refresh, 'access_expires_at' => now()->addSeconds($grant->expiresIn), 'verified_at' => now()]);

            return true;
        }, 3);
    }

    public function disconnect(Organization $organization, User $user): void
    {
        DB::transaction(function () use ($organization, $user): void {
            $member = $this->current($organization, $user);
            abort_if($member === null, 403);
            $connection = $this->locked($organization, $member);
            abort_unless($this->current($organization, $user)?->id === $member->id, 403);
            $connection->update(['generation' => $connection->generation + 1, 'subject' => null, 'account_email' => null, 'access_token' => null, 'refresh_token' => null, 'access_expires_at' => null, 'verified_at' => null, 'state_digest' => null, 'session_digest' => null, 'verifier' => null, 'attempt_expires_at' => null]);
        }, 3);
    }

    private function current(Organization $organization, User $user): ?Membership
    {
        $fresh = User::query()->find($user->id);

        return $fresh !== null && $fresh->hasVerifiedEmail() ? $this->access->activeMembership($fresh, $organization) : null;
    }

    private function locked(Organization $organization, Membership $member): PersonalGoogleCalendarConnection
    {
        DB::table('personal_google_calendar_connections')->insertOrIgnore(['organization_id' => $organization->id, 'membership_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);

        return PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)->lockForUpdate()->firstOrFail();
    }
}
