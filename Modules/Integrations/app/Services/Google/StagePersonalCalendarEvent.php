<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\PersonalCalendarOccurrence;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

final class StagePersonalCalendarEvent
{
    public function __construct(private readonly AccessControl $access, private readonly PersonalGoogleCalendarOAuth $oauth, private readonly AuditTrail $audit) {}

    /** Explicit owner opt-in for exactly one current occurrence. Returns an internal local receipt only. */
    public function stage(Organization $organization, User $actor, int $occurrence, int $expectedVersion, int $expectedGeneration, bool $requireConfirmedDestination = false): int
    {
        abort_unless($occurrence > 0 && $expectedVersion > 0 && $expectedGeneration > 0, 404);
        $namespace = config('integrations-google-calendar.event_namespace');
        abort_unless(is_string($namespace) && preg_match('/\A[a-z0-9-]{16,128}\z/', $namespace) === 1, 409);
        abort_unless(app()->bound(PersonalCalendarOccurrence::class), 404);
        $source = app(PersonalCalendarOccurrence::class);

        return DB::transaction(function () use ($organization, $actor, $occurrence, $expectedVersion, $expectedGeneration, $namespace, $source, $requireConfirmedDestination): int {
            $fresh = User::query()->whereKey($actor->id)->sharedLock()->first();
            $member = Membership::query()->where('organization_id', $organization->id)
                ->where('user_id', $actor->id)->lockForUpdate()->first();
            abort_unless($member?->status === 'active' && $fresh?->hasVerifiedEmail() === true
                && $this->access->activeMembership($fresh, $organization)?->id === $member->id, 404);

            $version = $source->lockEligibleVersion($organization->id, $member->id, $occurrence);
            abort_if($version === null, 404);
            abort_unless($version === $expectedVersion, 409);
            $connection = PersonalGoogleCalendarConnection::query()->where([
                'organization_id' => $organization->id,
                'membership_id' => $member->id,
            ])->whereNotNull('refresh_token')->lockForUpdate()->first();
            $binding = $this->oauth->clientBinding();
            abort_unless($connection instanceof PersonalGoogleCalendarConnection
                && $connection->generation === $expectedGeneration && $connection->grant_generation === $expectedGeneration
                && $connection->subject !== null
                && $binding !== null && $connection->grant_client_binding === $binding
                && $connection->state_digest === null, 409);
            $fresh = User::query()->find($actor->id);
            abort_unless($fresh?->hasVerifiedEmail() === true
                && $this->access->activeMembership($fresh, $organization)?->id === $member->id, 404);

            $provision = null;
            if ($requireConfirmedDestination) {
                $key = config('app.key');
                $provision = PersonalCalendarProvision::query()->where('organization_id', $organization->id)->where('connection_id', $connection->id)->lockForUpdate()->first();
                abort_unless($provision instanceof PersonalCalendarProvision && $provision->state === 'confirmed'
                    && $provision->generation === $connection->generation && $provision->client_binding === $binding
                    && is_string($key) && $key !== '' && $connection->subject !== ''
                    && hash_equals($provision->subject_fingerprint, hash_hmac('sha256', "pcal-provision-subject:v1\0".$connection->subject, $key))
                    && is_string($connection->refresh_token) && $connection->refresh_token !== ''
                    && is_string($provision->provider_calendar_id) && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $provision->provider_calendar_id) === 1, 409);
                // An expired/ambiguous connection flight is never recovered by a new selected occurrence.
                abort_if(DB::table('personal_calendar_outbox as j')->join('personal_calendar_event_maps as m', 'm.id', '=', 'j.map_id')
                    ->where('m.organization_id', $organization->id)->where('m.connection_id', $connection->id)
                    ->where('j.state', 'running')->where(fn ($q) => $q->whereNull('j.lease_expires_at')->orWhere('j.lease_expires_at', '<=', now()))->exists(), 409);
            }

            $identity = ['organization_id' => $organization->id, 'connection_id' => $connection->id, 'occurrence_id' => $occurrence];
            $eventId = 'ec'.hash('sha256', implode(':', ['calendar-event-v1', $namespace, $organization->id, $member->id, $occurrence]));
            $map = DB::table('personal_calendar_event_maps')->where($identity)->first(['id', 'generation', 'event_id', 'provision_id', 'owner_marker', 'confirmed_version', 'last_etag']);
            if ($map === null) {
                $mapId = DB::table('personal_calendar_event_maps')->insertGetId($identity + ['generation' => $expectedGeneration, 'event_id' => $eventId, 'provision_id' => $provision?->id]);
            } else {
                abort_unless((int) $map->generation === $expectedGeneration && $map->event_id === $eventId, 409);
                $mapId = (int) $map->id;
                if ($provision !== null) {
                    abort_unless(($map->provision_id !== null && (int) $map->provision_id === $provision->id)
                        || ($map->provision_id === null && $map->owner_marker === null && $map->confirmed_version === null && $map->last_etag === null), 409);
                }
            }

            $jobs = DB::table('personal_calendar_outbox')->where('map_id', $mapId);
            if ($requireConfirmedDestination) {
                abort_if((clone $jobs)->whereIn('state', ['running', 'needs_review'])->exists(), 409);
                if ($map !== null && $map->provision_id === null) {
                    DB::table('personal_calendar_event_maps')->where('id', $mapId)->update(['provision_id' => $provision->id]);
                }
            }
            $last = (clone $jobs)->orderByDesc('local_version')->first(['id', 'local_version', 'state']);
            if ($last !== null && (int) $last->local_version === $version) {
                abort_unless($last->state === 'pending', 409);

                return (int) $last->id;
            }
            abort_if($last !== null && (int) $last->local_version > $version, 409);
            (clone $jobs)->where('state', 'pending')->update(['state' => 'superseded', 'updated_at' => now()]);

            $id = (int) DB::table('personal_calendar_outbox')->insertGetId([
                'map_id' => $mapId,
                'local_version' => $version,
                'state' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($requireConfirmedDestination) {
                $this->audit->record($organization, $member, 'integration.personal_calendar_occurrence_queued', 'personal_calendar_outbox', $id, []);
            }

            return $id;
        }, 3);
    }

    /** Called only while holding the connection's row lock, in the generation-changing transaction. */
    public static function cancelPending(PersonalGoogleCalendarConnection $connection): void
    {
        DB::table('personal_calendar_outbox')->whereIn('state', ['pending', 'running'])
            ->whereIn('map_id', DB::table('personal_calendar_event_maps')->select('id')->where([
                'organization_id' => $connection->organization_id,
                'connection_id' => $connection->id,
            ]))->update(['state' => 'cancelled', 'lease_digest' => null, 'lease_expires_at' => null, 'updated_at' => now()]);
    }
}
