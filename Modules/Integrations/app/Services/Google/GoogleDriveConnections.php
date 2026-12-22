<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\GoogleDriveConnection;
use Modules\Integrations\Models\GoogleOauthAttempt;

final class GoogleDriveConnections
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly GoogleDriveOAuth $oauth,
    ) {}

    /** @return array{provider: string, state: string, displayName: string|null, lastVerifiedAt: string|null, canDisconnect: bool} */
    public function status(Organization $organization): array
    {
        $current = GoogleDriveConnection::query()->where('organization_id', $organization->id)
            ->first(['subject', 'account_email', 'verified_at', 'access_expires_at']);
        $connected = $current?->subject !== null;
        $usable = $current?->access_expires_at?->isFuture() === true;

        return [
            'provider' => 'google',
            'state' => ! $this->oauth->configured() ? 'not_configured' : ($connected ? ($usable ? 'connected' : 'reauthorization_required') : 'disconnected'),
            'displayName' => $current?->account_email,
            'lastVerifiedAt' => $current?->verified_at?->toIso8601String(),
            'canDisconnect' => $connected,
        ];
    }

    public function start(Organization $organization, User $user, #[\SensitiveParameter] string $session): string
    {
        abort_unless($this->oauth->configured(), 409);

        return DB::transaction(function () use ($organization, $user, $session): string {
            $connection = $this->locked($organization);
            $actor = $this->currentManager($organization, $user->id);
            abort_if($actor === null, 403);

            // Keep a single pending attempt per workspace. A newer start or local
            // disconnect invalidates an older callback, including one in flight.
            $connection->increment('generation');
            GoogleOauthAttempt::query()->where('organization_id', $organization->id)->delete();
            $state = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            GoogleOauthAttempt::create([
                'organization_id' => $organization->id,
                'membership_id' => $actor->id,
                'generation' => $connection->generation,
                'state_digest' => hash('sha256', $state),
                'session_digest' => hash('sha256', $session),
                'verifier' => $verifier,
                'expires_at' => now()->addMinutes(10),
            ]);

            return $this->oauth->authorizationUrl($state, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        });
    }

    /** @return array{organization: Organization, connected: bool} */
    public function complete(User $user, #[\SensitiveParameter] string $session, #[\SensitiveParameter] string $state, #[\SensitiveParameter] ?string $code, ?string $issuer): array
    {
        abort_unless($this->oauth->configured() && preg_match('/\A[a-f0-9]{64}\z/', $state) === 1, 404);
        abort_if($issuer !== null && $issuer !== GoogleDriveOAuth::ISSUER, 404);
        $attempt = GoogleOauthAttempt::query()->where('state_digest', hash('sha256', $state))->first();
        abort_unless($attempt instanceof GoogleOauthAttempt, 404);
        $organization = Organization::query()->findOrFail($attempt->organization_id);

        $verifier = DB::transaction(function () use ($organization, $attempt, $user, $session): string {
            $connection = $this->locked($organization);
            $claim = GoogleOauthAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first();
            $actor = $this->currentManager($organization, $user->id);
            abort_unless($claim instanceof GoogleOauthAttempt && $actor?->id === $claim->membership_id
                && $claim->organization_id === $organization->id && $claim->expires_at->isFuture()
                && $claim->generation === $connection->generation && $claim->consumed_at === null
                && hash_equals($claim->session_digest, hash('sha256', $session)), 404);
            $verifier = $claim->verifier;
            abort_if($verifier === null, 404);
            $claim->update(['verifier' => null, 'consumed_at' => now()]);

            return $verifier;
        });

        if ($code === null) {
            return ['organization' => $organization, 'connected' => false];
        }
        $grant = $this->oauth->exchange($code, $verifier);
        $identity = $grant !== null ? $this->oauth->identify($grant) : null;
        if ($grant === null || $identity === null) {
            return ['organization' => $organization, 'connected' => false];
        }

        $saved = DB::transaction(function () use ($organization, $attempt, $grant, $identity, $user): bool {
            $connection = $this->locked($organization);
            $actor = $this->currentManager($organization, $user->id);
            abort_unless($connection->generation === $attempt->generation && $actor?->id === $attempt->membership_id, 404);

            // Only reuse a refresh credential for the same verified Google account.
            $refresh = $grant->refreshToken ?? ($connection->subject === $identity['subject'] ? $connection->refresh_token : null);
            if ($refresh === null) {
                return false;
            }
            $connection->update([
                // A copy form opened during consent must not silently switch destinations.
                'generation' => $connection->generation + 1,
                'subject' => $identity['subject'],
                'account_email' => $identity['email'],
                'access_token' => $grant->accessToken,
                'refresh_token' => $refresh,
                'access_expires_at' => now()->addSeconds($grant->expiresIn),
                'verified_at' => now(),
                'disconnected_at' => null,
            ]);
            $this->audit->record($organization, $actor, 'integration.google_connected', 'google_drive_connection', $connection->id);

            return true;
        });

        return ['organization' => $organization, 'connected' => $saved];
    }

    public function disconnect(Organization $organization, User $user): void
    {
        DB::transaction(function () use ($organization, $user): void {
            $connection = $this->locked($organization);
            $actor = $this->currentManager($organization, $user->id);
            abort_if($actor === null, 403);
            $hadConnection = $connection->subject !== null;
            $connection->update([
                'generation' => $connection->generation + 1,
                'subject' => null,
                'account_email' => null,
                'access_token' => null,
                'refresh_token' => null,
                'access_expires_at' => null,
                'verified_at' => null,
                'disconnected_at' => now(),
            ]);
            GoogleOauthAttempt::query()->where('organization_id', $organization->id)->delete();
            if ($hadConnection) {
                $this->audit->record($organization, $actor, 'integration.google_disconnected', 'google_drive_connection', $connection->id);
            }
        });
    }

    private function currentManager(Organization $organization, int $userId): ?Membership
    {
        $user = User::query()->find($userId);
        if ($user === null || ! $this->access->hasPermission($user, $organization, 'integrations.manage')) {
            return null;
        }

        return $this->access->activeMembership($user, $organization);
    }

    private function locked(Organization $organization): GoogleDriveConnection
    {
        DB::table('google_drive_connections')->insertOrIgnore([
            'organization_id' => $organization->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return GoogleDriveConnection::query()->where('organization_id', $organization->id)->lockForUpdate()->firstOrFail();
    }
}
