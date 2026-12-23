<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Closure;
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
        $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)->first(['subject', 'account_email', 'access_expires_at', 'verified_at', 'grant_client_binding', 'generation', 'grant_generation', 'state_digest']);
        $binding = $this->oauth->clientBinding();
        $state = $binding === null ? 'not_configured' : ($connection?->subject === null ? 'disconnected' : (
            $connection->grant_client_binding === $binding && $connection->grant_generation === $connection->generation && $connection->state_digest === null && $connection->access_expires_at?->isFuture() === true ? 'connected' : 'reauthorization_required'
        ));

        return ['provider' => 'google_calendar', 'state' => $state, 'displayName' => $connection?->account_email, 'lastVerifiedAt' => $connection?->verified_at?->toIso8601String()];
    }

    public function start(Organization $organization, User $user, #[\SensitiveParameter] string $session, ?Closure $activationFence = null): string
    {
        $activationFence?->__invoke();
        $binding = $this->oauth->clientBinding();
        abort_if($binding === null, 409);
        abort_if($session === '' || strlen($session) > 1024, 404);

        return DB::transaction(function () use ($organization, $user, $session, $binding, $activationFence): string {
            $activationFence?->__invoke();
            $member = $this->current($organization, $user);
            abort_if($member === null, 403);
            $connection = $this->locked($organization, $member);
            abort_unless($this->current($organization, $user)?->id === $member->id, 403);
            $activationFence?->__invoke();
            $state = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            StagePersonalCalendarEvent::cancelPending($connection);
            PersonalCalendarProvisioning::invalidateForConnection($connection);
            $connection->update(['generation' => $connection->generation + 1, 'state_digest' => hash('sha256', $state), 'session_digest' => hash('sha256', $session), 'attempt_client_binding' => $binding, 'verifier' => $verifier, 'attempt_expires_at' => now()->addMinutes(10)]);

            return $this->oauth->authorizationUrl($state, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        }, 3);
    }

    public function complete(Organization $organization, User $user, #[\SensitiveParameter] string $session, #[\SensitiveParameter] string $state, #[\SensitiveParameter] ?string $code, ?string $issuer, ?Closure $activationFence = null): bool
    {
        $activationFence?->__invoke();
        $binding = $this->oauth->clientBinding();
        abort_unless($binding !== null && $session !== '' && preg_match('/\A[a-f0-9]{64}\z/', $state) === 1 && strlen($session) <= 1024, 404);
        abort_if($issuer !== null && $issuer !== PersonalGoogleCalendarOAuth::ISSUER, 404);
        abort_if($code !== null && preg_match('/\A[!-~]{1,4096}\z/', $code) !== 1, 404);
        $claimed = DB::transaction(function () use ($organization, $user, $session, $state, $binding, $activationFence): array {
            $activationFence?->__invoke();
            $member = $this->current($organization, $user);
            abort_if($member === null, 404);
            $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)->lockForUpdate()->first();
            abort_unless($connection instanceof PersonalGoogleCalendarConnection && $connection->state_digest !== null && $connection->session_digest !== null && $connection->verifier !== null
                && $connection->attempt_expires_at?->isFuture() === true && $connection->attempt_client_binding === $binding
                && hash_equals($connection->state_digest, hash('sha256', $state))
                && hash_equals($connection->session_digest, hash('sha256', $session))
                && $this->current($organization, $user)?->id === $member->id, 404);
            $verifier = $connection->verifier;
            $connection->update(['state_digest' => null, 'session_digest' => null, 'attempt_client_binding' => null, 'verifier' => null, 'attempt_expires_at' => null]);

            return ['member' => $member->id, 'generation' => $connection->generation, 'verifier' => $verifier];
        }, 3);
        if ($code === null) {
            return false;
        }

        // Direct backchannel grant exchange, verified provider userinfo. No ID token
        // is interpreted and no external provider can log a member into Workspace.
        $this->assertClaimCurrent($organization, $user, $binding, $claimed['member'], $claimed['generation']);
        $activationFence?->__invoke();
        $grant = $this->oauth->exchange($code, $claimed['verifier']);
        if ($grant === null) {
            return false;
        }
        // Do not use even a just-exchanged access token after revocation or replacement.
        $this->assertClaimCurrent($organization, $user, $binding, $claimed['member'], $claimed['generation']);
        $activationFence?->__invoke();
        $identity = $this->oauth->identify($grant);
        if ($identity === null) {
            return false;
        }

        return DB::transaction(function () use ($organization, $user, $claimed, $grant, $identity, $binding, $activationFence): bool {
            $activationFence?->__invoke();
            $member = Membership::query()->where('organization_id', $organization->id)->where('user_id', $user->id)->whereKey($claimed['member'])->lockForUpdate()->first();
            abort_unless($member?->status === 'active', 404);
            $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $claimed['member'])->lockForUpdate()->first();
            abort_unless($connection instanceof PersonalGoogleCalendarConnection && $connection->generation === $claimed['generation']
                && $this->current($organization, $user)?->id === $claimed['member'] && $this->oauth->clientBinding() === $binding, 404);
            $refresh = $grant->refreshToken ?? ($connection->subject === $identity['subject'] && $connection->grant_client_binding === $binding ? $connection->refresh_token : null);
            if ($refresh === null) {
                return false;
            }
            $activationFence?->__invoke();
            StagePersonalCalendarEvent::cancelPending($connection);
            PersonalCalendarProvisioning::invalidateForConnection($connection);
            $connection->update(['generation' => $connection->generation + 1, 'grant_generation' => $connection->generation + 1, 'subject' => $identity['subject'], 'grant_client_binding' => $binding, 'account_email' => $identity['email'], 'access_token' => $grant->accessToken, 'refresh_token' => $refresh, 'access_expires_at' => now()->addSeconds($grant->expiresIn), 'verified_at' => now()]);

            return true;
        }, 3);
    }

    /** Resolve only a current, exact session-bound own attempt. The organization never comes from the callback URL.
     * @return array{organization:Organization,connected:bool}
     */
    public function completeFromSession(
        User $user,
        #[\SensitiveParameter] string $session,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] ?string $code,
        ?string $issuer,
        Closure $activationFence,
    ): array {
        $activationFence();
        abort_unless($session !== '' && strlen($session) <= 1024 && preg_match('/\A[a-f0-9]{64}\z/', $state) === 1, 404);
        $fresh = User::query()->find($user->id);
        abort_unless($fresh instanceof User && $fresh->hasVerifiedEmail(), 404);
        $organizationId = DB::table('personal_google_calendar_connections as c')
            ->join('memberships as m', fn ($join) => $join->on('m.organization_id', 'c.organization_id')->on('m.id', 'c.membership_id'))
            ->where('c.state_digest', hash('sha256', $state))
            ->where('c.session_digest', hash('sha256', $session))
            ->where('c.attempt_expires_at', '>', now())
            ->where('m.user_id', $fresh->id)->where('m.status', 'active')->value('c.organization_id');
        abort_if($organizationId === null, 404);
        $organization = Organization::query()->findOrFail((int) $organizationId);

        return ['organization' => $organization, 'connected' => $this->complete($organization, $fresh, $session, $state, $code, $issuer, $activationFence)];
    }

    public function disconnect(Organization $organization, User $user): void
    {
        DB::transaction(function () use ($organization, $user): void {
            $member = $this->current($organization, $user);
            abort_if($member === null, 403);
            $connection = $this->locked($organization, $member);
            abort_unless($this->current($organization, $user)?->id === $member->id, 403);
            StagePersonalCalendarEvent::cancelPending($connection);
            PersonalCalendarProvisioning::invalidateForConnection($connection);
            $connection->update(['generation' => $connection->generation + 1, 'grant_generation' => null, 'subject' => null, 'grant_client_binding' => null, 'account_email' => null, 'access_token' => null, 'refresh_token' => null, 'access_expires_at' => null, 'verified_at' => null, 'state_digest' => null, 'session_digest' => null, 'attempt_client_binding' => null, 'verifier' => null, 'attempt_expires_at' => null]);
        }, 3);
    }

    private function assertClaimCurrent(Organization $organization, User $user, string $binding, int $member, int $generation): void
    {
        abort_unless($this->oauth->clientBinding() === $binding && $this->current($organization, $user)?->id === $member
            && PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member)->where('generation', $generation)->exists(), 404);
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
