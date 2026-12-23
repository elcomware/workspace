<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\PersonalCalendarOccurrence;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

/**
 * Internal single-job runner; queued callers supply the activation fence. No routes or calendar creation.
 * Ambiguous mutation and expired lease are never automatically retried or reclaimed.
 */
final class DeliverPersonalCalendarEvent
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly PersonalGoogleCalendarOAuth $oauth,
        private readonly PersonalGoogleCalendarTransport $transport,
    ) {}

    public function deliver(Organization $organization, User $owner, int $jobId, ?\Closure $activationFence = null): CalendarTransportState
    {
        $activationFence?->__invoke();
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Calendar dispatch cannot run inside a database transaction.');
        }
        abort_unless($jobId > 0 && app()->bound(PersonalCalendarOccurrence::class), 404);
        $lease = bin2hex(random_bytes(32));
        $digest = hash('sha256', $lease);
        $fence = fn () => DB::transaction(fn () => $this->locked($organization, $owner, $jobId, $digest), 3);

        $initial = DB::transaction(function () use ($organization, $owner, $jobId, $digest): array {
            $data = $this->locked($organization, $owner, $jobId, null);
            // One event flight per connection; a refresh rotating the grant cannot race another event worker.
            abort_if(DB::table('personal_calendar_outbox as jobs')->join('personal_calendar_event_maps as maps', 'maps.id', '=', 'jobs.map_id')
                ->where('maps.organization_id', $organization->id)->where('maps.connection_id', $data['grant']->id)
                ->where('jobs.state', 'running')->exists(), 409);
            abort_if(DB::table('personal_calendar_outbox')->where('map_id', $data['map'])->where('state', 'needs_review')->exists(), 409);
            DB::table('personal_calendar_outbox')->where('id', $jobId)->update([
                'state' => 'running', 'lease_digest' => $digest, 'lease_expires_at' => now()->addSeconds(90), 'updated_at' => now(),
            ]);
            DB::table('personal_calendar_event_maps')->where('id', $data['map'])->update([
                'provision_id' => $data['provision'], 'owner_marker' => $data['marker'],
            ]);

            return $data;
        }, 3);

        // Build solely from version-pinned timing; no private title, notes, links or attendee reaches Google.
        $timing = $initial['timing'];
        $draft = $timing['start'] === null && $timing['end'] === null
            ? CalendarEventDraft::allDay($initial['event'], 'Workspace task', $initial['marker'], $timing['day'])
            : CalendarEventDraft::timed($initial['event'], 'Workspace task', $initial['marker'],
                new DateTimeImmutable($timing['start'] ?? throw new LogicException('Incomplete calendar start.'), new DateTimeZone('UTC')),
                new DateTimeImmutable($timing['end'] ?? throw new LogicException('Incomplete calendar end.'), new DateTimeZone('UTC')));
        $data = $fence();
        $access = $data['grant']->access_token;
        if (! is_string($access) || $data['grant']->access_expires_at?->gt(now()->addSeconds(30)) !== true) {
            $refresh = $data['grant']->refresh_token;
            abort_unless(is_string($refresh) && $refresh !== '', 409);
            $activationFence?->__invoke();
            $rotated = $this->oauth->refresh($refresh, $data['binding']);
            if ($rotated === null) {
                return $this->persist($organization, $owner, $jobId, $digest, new CalendarTransportReceipt(CalendarTransportState::Reauthorize));
            }
            // Compare exact previous credential while still in the same lease. Never save into a replaced grant.
            DB::transaction(function () use ($organization, $owner, $jobId, $digest, $refresh, $rotated): void {
                $current = $this->locked($organization, $owner, $jobId, $digest)['grant'];
                abort_unless(is_string($current->refresh_token) && hash_equals($current->refresh_token, $refresh), 409);
                $current->update([
                    'access_token' => $rotated->accessToken,
                    'access_expires_at' => now()->addSeconds($rotated->expiresIn),
                    'refresh_token' => $rotated->refreshToken ?? $refresh,
                ]);
            }, 3);
            $access = $rotated->accessToken;
        }

        $beforeRequest = function () use ($fence, $access, $data, $activationFence): void {
            $activationFence?->__invoke();
            $live = $fence();
            abort_unless($live['binding'] === $data['binding'] && $live['calendar'] === $data['calendar']
                && $live['etag'] === $data['etag'] && is_string($live['grant']->access_token)
                && hash_equals($live['grant']->access_token, $access)
                && $live['grant']->access_expires_at?->isFuture() === true, 409);
        };
        $receipt = $data['etag'] === null
            ? $this->transport->insert($access, $data['binding'], $data['calendar'], $draft, $beforeRequest)
            : $this->transport->update($access, $data['binding'], $data['calendar'], $draft, $data['etag'], $beforeRequest);

        return $this->persist($organization, $owner, $jobId, $digest, $receipt);
    }

    /**
     * @return array{grant:PersonalGoogleCalendarConnection,binding:string,calendar:string,etag:?string,event:string,marker:string,map:int,provision:int,timing:array{version:int,day:string,start:?string,end:?string}}
     */
    private function locked(Organization $organization, User $owner, int $jobId, ?string $leaseDigest): array
    {
        $actor = User::query()->whereKey($owner->id)->sharedLock()->first();
        $member = Membership::query()->where(['organization_id' => $organization->id, 'user_id' => $owner->id])->lockForUpdate()->first();
        abort_unless($actor instanceof User && $actor->hasVerifiedEmail() && $member instanceof Membership
            && $member->status === 'active' && $this->access->activeMembership($actor, $organization)?->id === $member->id, 404);
        // Unlocked discovery reads identifiers only; every identity and state is checked again after canonical locks.
        $hint = DB::table('personal_calendar_outbox as jobs')->join('personal_calendar_event_maps as maps', 'maps.id', '=', 'jobs.map_id')
            ->join('personal_google_calendar_connections as grants', 'grants.id', '=', 'maps.connection_id')
            ->where('jobs.id', $jobId)->where('maps.organization_id', $organization->id)
            ->where('grants.organization_id', $organization->id)->where('grants.membership_id', $member->id)
            ->first(['maps.occurrence_id', 'maps.connection_id', 'maps.id as map_id']);
        abort_if($hint === null, 404);
        $timing = app(PersonalCalendarOccurrence::class)->lockEligibleTiming($organization->id, $member->id, (int) $hint->occurrence_id);
        abort_if($timing === null, 409);
        $grant = PersonalGoogleCalendarConnection::query()->where([
            'id' => (int) $hint->connection_id, 'organization_id' => $organization->id, 'membership_id' => $member->id,
        ])->lockForUpdate()->first();
        $binding = $this->oauth->clientBinding();
        $key = config('app.key');
        abort_unless($grant instanceof PersonalGoogleCalendarConnection && $binding !== null
            && is_string($key) && $key !== '' && $grant->generation === $grant->grant_generation
            && $grant->grant_client_binding === $binding && $grant->state_digest === null
            && is_string($grant->subject) && $grant->subject !== '', 409);
        $provision = PersonalCalendarProvision::query()->where([
            'organization_id' => $organization->id, 'connection_id' => $grant->id,
        ])->lockForUpdate()->first();
        abort_unless($provision instanceof PersonalCalendarProvision && $provision->state === 'confirmed'
            && $provision->generation === $grant->generation && $provision->client_binding === $binding
            && hash_equals($provision->subject_fingerprint, hash_hmac('sha256', "pcal-provision-subject:v1\0".$grant->subject, $key))
            && is_string($provision->provider_calendar_id) && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $provision->provider_calendar_id) === 1, 409);
        $map = DB::table('personal_calendar_event_maps')->where([
            'id' => $hint->map_id, 'organization_id' => $organization->id,
            'connection_id' => $grant->id, 'occurrence_id' => $hint->occurrence_id, 'generation' => $grant->generation,
        ])->lockForUpdate()->first();
        abort_unless($map !== null && ($map->provision_id === null || (int) $map->provision_id === $provision->id)
            && ($leaseDigest === null || ((int) $map->provision_id === $provision->id && is_string($map->owner_marker))), 409);
        $job = DB::table('personal_calendar_outbox')->where(['id' => $jobId, 'map_id' => $map->id])
            ->when($leaseDigest !== null, fn ($query) => $query->where('lease_expires_at', '>', now()))
            ->lockForUpdate()->first();
        abort_unless($job !== null && (int) $job->local_version === $timing['version'], 409);
        abort_unless($leaseDigest === null ? $job->state === 'pending' : (
            $job->state === 'running' && is_string($job->lease_digest) && hash_equals($job->lease_digest, $leaseDigest)
        ), 409);

        return [
            'grant' => $grant, 'binding' => $binding, 'calendar' => $provision->provider_calendar_id,
            'etag' => $map->last_etag === null ? null : (string) $map->last_etag,
            'event' => (string) $map->event_id, 'marker' => $map->owner_marker === null ? bin2hex(random_bytes(32)) : (string) $map->owner_marker,
            'map' => (int) $map->id, 'provision' => $provision->id, 'timing' => $timing,
        ];
    }

    private function persist(Organization $organization, User $owner, int $jobId, string $digest, CalendarTransportReceipt $receipt): CalendarTransportState
    {
        return DB::transaction(function () use ($organization, $owner, $jobId, $digest, $receipt): CalendarTransportState {
            $data = $this->locked($organization, $owner, $jobId, $digest);
            $confirmed = $receipt->state === CalendarTransportState::Confirmed && $receipt->etag !== null;
            if ($confirmed) {
                DB::table('personal_calendar_event_maps')->where('id', $data['map'])->update([
                    'last_etag' => $receipt->etag, 'confirmed_version' => $data['timing']['version'],
                ]);
            }
            DB::table('personal_calendar_outbox')->where('id', $jobId)->update([
                'state' => $confirmed ? 'delivered' : 'needs_review',
                'lease_digest' => null, 'lease_expires_at' => null, 'updated_at' => now(),
            ]);

            return $receipt->state;
        }, 3);
    }
}
