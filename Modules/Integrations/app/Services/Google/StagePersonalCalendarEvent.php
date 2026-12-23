<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\PersonalCalendarOccurrence;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

final class StagePersonalCalendarEvent
{
    public function __construct(private readonly AccessControl $access, private readonly PersonalGoogleCalendarOAuth $oauth) {}

    /** Explicit owner opt-in for exactly one current occurrence. Returns an internal local receipt only. */
    public function stage(Organization $organization, User $actor, int $occurrence, int $expectedVersion, int $expectedGeneration): int
    {
        abort_unless($occurrence > 0 && $expectedVersion > 0 && $expectedGeneration > 0, 404);
        $namespace = config('integrations-google-calendar.event_namespace');
        abort_unless(is_string($namespace) && preg_match('/\A[a-z0-9-]{16,128}\z/', $namespace) === 1, 409);
        abort_unless(app()->bound(PersonalCalendarOccurrence::class), 404);
        $source = app(PersonalCalendarOccurrence::class);

        return DB::transaction(function () use ($organization, $actor, $occurrence, $expectedVersion, $expectedGeneration, $namespace, $source): int {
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

            $identity = ['organization_id' => $organization->id, 'connection_id' => $connection->id, 'occurrence_id' => $occurrence];
            $eventId = 'ec'.hash('sha256', implode(':', ['calendar-event-v1', $namespace, $organization->id, $member->id, $occurrence]));
            $map = DB::table('personal_calendar_event_maps')->where($identity)->first(['id', 'generation', 'event_id']);
            if ($map === null) {
                $mapId = DB::table('personal_calendar_event_maps')->insertGetId($identity + ['generation' => $expectedGeneration, 'event_id' => $eventId]);
            } else {
                abort_unless((int) $map->generation === $expectedGeneration && $map->event_id === $eventId, 409);
                $mapId = (int) $map->id;
            }

            $jobs = DB::table('personal_calendar_outbox')->where('map_id', $mapId);
            $last = (clone $jobs)->orderByDesc('local_version')->first(['id', 'local_version', 'state']);
            if ($last !== null && (int) $last->local_version === $version) {
                abort_unless($last->state === 'pending', 409);

                return (int) $last->id;
            }
            abort_if($last !== null && (int) $last->local_version > $version, 409);
            (clone $jobs)->where('state', 'pending')->update(['state' => 'superseded', 'updated_at' => now()]);

            return DB::table('personal_calendar_outbox')->insertGetId([
                'map_id' => $mapId,
                'local_version' => $version,
                'state' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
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
