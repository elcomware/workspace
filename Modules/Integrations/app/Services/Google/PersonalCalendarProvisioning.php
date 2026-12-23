<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

/** Local-only explicit owner opt-in and single-use create claim. No provider calls. */
final class PersonalCalendarProvisioning
{
    private const int DISPATCH_SECONDS = 60;

    public function __construct(private readonly AccessControl $access, private readonly PersonalGoogleCalendarOAuth $oauth) {}

    /** @return array{id:int,state:string} */
    public function request(Organization $organization, User $actor, int $generation, bool $requireFreshAccess = false): array
    {
        return DB::transaction(function () use ($organization, $actor, $generation, $requireFreshAccess): array {
            $grant = $this->lockGrant($organization, $actor, $generation);
            if ($requireFreshAccess) {
                $this->freshAuthorization($grant['connection'], $grant['binding']);
            }
            $query = PersonalCalendarProvision::query()->where([
                'organization_id' => $organization->id, 'connection_id' => $grant['connection']->id,
            ]);
            $row = (clone $query)->lockForUpdate()->first();
            if ($row === null) {
                $row = PersonalCalendarProvision::query()->create([
                    'organization_id' => $organization->id,
                    'connection_id' => $grant['connection']->id,
                    'generation' => $generation,
                    'client_binding' => $grant['binding'],
                    'subject_fingerprint' => $grant['fingerprint'],
                    'state' => 'ready',
                ]);
            }
            $this->exact($row, $generation, $grant['binding'], $grant['fingerprint']);
            abort_unless(in_array($row->state, ['ready', 'sending', 'confirmed'], true), 409);
            if ($row->state === 'ready') {
                abort_unless($row->isUnusedReady(), 409);
            }

            return ['id' => $row->id, 'state' => $row->state];
        }, 3);
    }

    /** The one raw capability is returned only after the irrevocable sending transition commits. */
    public function begin(Organization $organization, User $actor, int $generation, int $id, bool $requireFreshAccess = false): string
    {
        $this->outsideTransaction();

        return DB::transaction(function () use ($organization, $actor, $generation, $id, $requireFreshAccess): string {
            $grant = $this->lockGrant($organization, $actor, $generation);
            $row = $this->lockedProvision($organization, $id, $generation, $grant);
            if ($requireFreshAccess) {
                $this->freshAuthorization($grant['connection'], $grant['binding']);
            }
            abort_unless($row->isUnusedReady(), 409);
            $capability = bin2hex(random_bytes(32));
            $row->update(['state' => 'sending', 'attempt_digest' => hash('sha256', $capability), 'sending_at' => now()]);

            return $capability;
        }, 3);
    }

    /** Internal compatibility mark. Actual worker uses credential-bound authorization. */
    public function authorizeDispatch(
        Organization $organization,
        User $actor,
        int $generation,
        int $id,
        #[\SensitiveParameter] string $capability,
    ): void {
        $this->claimDispatch($organization, $actor, $generation, $id, $capability, false);
    }

    /** A private credential leaves this transaction only after the dispatch mark commits. */
    public function authorizeCreateDispatch(Organization $organization, User $actor, int $generation, int $id, #[\SensitiveParameter] string $capability): PersonalCalendarCreateAuthorization
    {
        return $this->claimDispatch($organization, $actor, $generation, $id, $capability, true) ?? throw new LogicException('Missing committed authorization.');
    }

    public function assertCurrentCreateDispatch(Organization $organization, User $actor, int $generation, int $id, #[\SensitiveParameter] string $capability, #[\SensitiveParameter] PersonalCalendarCreateAuthorization $authorization): void
    {
        $this->outsideTransaction();
        DB::transaction(function () use ($organization, $actor, $generation, $id, $capability, $authorization): void {
            $grant = $this->lockGrant($organization, $actor, $generation);
            $row = $this->lockedProvision($organization, $id, $generation, $grant);
            $this->requireCapability($row, $capability);
            abort_unless($row->state === 'sending' && $row->dispatched_at !== null
                && $row->sending_at?->addSeconds(self::DISPATCH_SECONDS)->isFuture() === true, 409);
            $current = $this->freshAuthorization($grant['connection'], $grant['binding']);
            abort_unless(hash_equals($current->access(), $authorization->access()) && hash_equals($current->binding(), $authorization->binding()), 409);
        }, 3);
    }

    private function claimDispatch(Organization $organization, User $actor, int $generation, int $id, #[\SensitiveParameter] string $capability, bool $fresh): ?PersonalCalendarCreateAuthorization
    {
        $this->outsideTransaction();

        return DB::transaction(function () use ($organization, $actor, $generation, $id, $capability, $fresh): ?PersonalCalendarCreateAuthorization {
            $grant = $this->lockGrant($organization, $actor, $generation);
            $row = $this->lockedProvision($organization, $id, $generation, $grant);
            $this->requireCapability($row, $capability);
            abort_unless($row->state === 'sending' && $row->dispatched_at === null
                && $row->sending_at?->addSeconds(self::DISPATCH_SECONDS)->isFuture() === true, 409);
            $authorization = $fresh ? $this->freshAuthorization($grant['connection'], $grant['binding']) : null;
            $row->update(['dispatched_at' => now()]);

            return $authorization;
        }, 3);
    }

    private function freshAuthorization(PersonalGoogleCalendarConnection $connection, string $binding): PersonalCalendarCreateAuthorization
    {
        $access = $connection->access_token;
        abort_unless(is_string($access) && preg_match('/\A[!-~]{1,4096}\z/', $access) === 1
            && $connection->access_expires_at?->gt(now()->addSeconds(30)) === true, 409);

        return new PersonalCalendarCreateAuthorization($access, $binding);
    }

    /** Returns only a local state. A late provider receipt cannot recreate a local destination. */
    public function finish(
        Organization $organization,
        User $actor,
        int $generation,
        int $id,
        #[\SensitiveParameter] string $capability,
        CalendarTransportReceipt $receipt,
    ): string {
        $this->outsideTransaction();

        return DB::transaction(function () use ($organization, $actor, $generation, $id, $capability, $receipt): string {
            $row = $this->lockProvision($organization, $actor, $generation, $id);
            $this->requireCapability($row, $capability);
            abort_unless($row->state === 'sending' && $row->dispatched_at !== null, 409);
            $calendar = $receipt->calendarId;
            $confirmed = $receipt->state === CalendarTransportState::Confirmed
                && is_string($calendar) && strlen($calendar) <= 254
                && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $calendar) === 1;
            $state = $confirmed ? 'confirmed' : 'needs_review';
            $row->update([
                'state' => $state,
                'provider_calendar_id' => $confirmed ? $calendar : null,
                'finished_at' => now(),
            ]);

            return $state;
        }, 3);
    }

    /** Connection lifecycle calls this in its existing generation-changing locked transaction. */
    public static function invalidateForConnection(PersonalGoogleCalendarConnection $connection): void
    {
        PersonalCalendarProvision::query()->where(['organization_id' => $connection->organization_id, 'connection_id' => $connection->id])
            ->whereIn('state', ['ready', 'sending', 'confirmed'])
            ->update(['state' => 'invalidated', 'finished_at' => now()]);
    }

    /** @return array{connection:PersonalGoogleCalendarConnection,binding:string,fingerprint:string} */
    private function lockGrant(Organization $organization, User $actor, int $generation): array
    {
        $fresh = User::query()->whereKey($actor->id)->sharedLock()->first();
        abort_unless($fresh instanceof User && $fresh->hasVerifiedEmail(), 404);
        $membership = Membership::query()->where(['organization_id' => $organization->id, 'user_id' => $fresh->id])
            ->lockForUpdate()->first();
        abort_unless($membership instanceof Membership && $membership->status === 'active'
            && $this->access->activeMembership($fresh, $organization)?->id === $membership->id, 404);

        $connection = PersonalGoogleCalendarConnection::query()->where([
            'organization_id' => $organization->id, 'membership_id' => $membership->id,
        ])->lockForUpdate()->first();
        $binding = $this->oauth->clientBinding();
        $key = config('app.key');
        abort_unless($connection instanceof PersonalGoogleCalendarConnection && $binding !== null
            && is_string($key) && $key !== '' && $connection->generation === $generation && $generation > 0
            && $connection->grant_generation === $generation && $connection->grant_client_binding === $binding
            && is_string($connection->subject) && $connection->subject !== '' && $connection->state_digest === null
            && is_string($connection->refresh_token) && $connection->refresh_token !== '', 409);

        return [
            'connection' => $connection, 'binding' => $binding,
            'fingerprint' => hash_hmac('sha256', "pcal-provision-subject:v1\0".$connection->subject, $key),
        ];
    }

    private function lockProvision(Organization $organization, User $actor, int $generation, int $id): PersonalCalendarProvision
    {
        return $this->lockedProvision($organization, $id, $generation, $this->lockGrant($organization, $actor, $generation));
    }

    /** @param array{connection:PersonalGoogleCalendarConnection,binding:string,fingerprint:string} $grant */
    private function lockedProvision(Organization $organization, int $id, int $generation, array $grant): PersonalCalendarProvision
    {
        $row = PersonalCalendarProvision::query()->where([
            'organization_id' => $organization->id, 'connection_id' => $grant['connection']->id, 'id' => $id,
        ])->lockForUpdate()->first();
        abort_unless($row instanceof PersonalCalendarProvision, 404);
        $this->exact($row, $generation, $grant['binding'], $grant['fingerprint']);

        return $row;
    }

    private function exact(PersonalCalendarProvision $row, int $generation, string $binding, string $fingerprint): void
    {
        abort_unless($row->generation === $generation && $row->client_binding === $binding
            && hash_equals($row->subject_fingerprint, $fingerprint), 409);
    }

    private function requireCapability(PersonalCalendarProvision $row, #[\SensitiveParameter] string $capability): void
    {
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/', $capability) === 1 && $row->attempt_digest !== null
            && hash_equals($row->attempt_digest, hash('sha256', $capability)), 404);
    }

    private function outsideTransaction(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Calendar provisioning capability requires an outermost commit.');
        }
    }
}
