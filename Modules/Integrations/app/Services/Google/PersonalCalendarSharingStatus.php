<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\PersonalCalendarOccurrence;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;

/** Bounded owner-only local receipts. No remote requests, private task fields, or provider identifiers. */
final class PersonalCalendarSharingStatus
{
    public function __construct(private readonly AccessControl $access, private readonly PersonalCalendarActivation $activation, private readonly PersonalGoogleCalendarOAuth $oauth) {}

    /** @param list<int> $occurrences
     * @return array{generation:?int,items:list<array{occurrence:int,version:int,state:string,canShare:bool,sentVersion:?int}>}
     */
    public function read(Organization $organization, User $actor, array $occurrences): array
    {
        $fresh = User::query()->find($actor->id);
        $member = $fresh instanceof User && $fresh->hasVerifiedEmail() ? $this->access->activeMembership($fresh, $organization) : null;
        abort_if($member === null, 404);
        abort_unless(count($occurrences) <= 25, 422);
        if (! app()->bound(PersonalCalendarOccurrence::class)) {
            return ['generation' => null, 'items' => []];
        }
        $versions = app(PersonalCalendarOccurrence::class)->eligibleVersions($organization->id, $member->id, $occurrences);
        if ($versions === []) {
            return ['generation' => null, 'items' => []];
        }
        $connection = PersonalGoogleCalendarConnection::query()->where('organization_id', $organization->id)->where('membership_id', $member->id)
            ->select(['id', 'generation', 'grant_generation', 'subject', 'grant_client_binding', 'state_digest'])
            ->selectRaw('CASE WHEN refresh_token IS NOT NULL THEN 1 ELSE 0 END AS has_refresh')->first();
        $binding = $this->oauth->clientBinding();
        $namespace = config('integrations-google-calendar.event_namespace');
        $key = config('app.key');
        $provision = $connection === null ? null : PersonalCalendarProvision::query()->where('organization_id', $organization->id)->where('connection_id', $connection->id)
            ->first(['id', 'generation', 'client_binding', 'subject_fingerprint', 'state', 'provider_calendar_id']);
        // Confirmed calendars may refresh expired access once in the existing worker. This is not proof of current remote access.
        $ready = $this->activation->enabled() && is_string($namespace) && preg_match('/\A[a-z0-9-]{16,128}\z/', $namespace) === 1
            && $connection !== null && $connection->generation > 0 && $connection->grant_generation === $connection->generation
            && $connection->state_digest === null && is_string($connection->subject) && $connection->subject !== ''
            && (int) $connection->getAttribute('has_refresh') === 1 && $binding !== null && $connection->grant_client_binding === $binding
            && $provision !== null && $provision->state === 'confirmed' && $provision->generation === $connection->generation
            && $provision->client_binding === $binding && is_string($key) && $key !== ''
            && hash_equals($provision->subject_fingerprint, hash_hmac('sha256', "pcal-provision-subject:v1\0".$connection->subject, $key))
            && is_string($provision->provider_calendar_id) && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $provision->provider_calendar_id) === 1;
        $maps = $connection === null ? collect([]) : DB::table('personal_calendar_event_maps')->where('organization_id', $organization->id)
            ->where('connection_id', $connection->id)->whereIntegerInRaw('occurrence_id', array_keys($versions))
            ->get(['id', 'occurrence_id', 'generation', 'provision_id', 'confirmed_version', 'last_etag', 'owner_marker', 'event_id'])->keyBy('occurrence_id');
        $mapIds = $maps->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $latest = $mapIds === [] ? collect([]) : DB::table('personal_calendar_outbox as j')->whereIntegerInRaw('j.map_id', $mapIds)
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('personal_calendar_outbox as newer')
                ->whereColumn('newer.map_id', 'j.map_id')->whereColumn('newer.local_version', '>', 'j.local_version'))
            ->get(['j.map_id', 'j.local_version', 'j.state', 'j.lease_expires_at'])->keyBy('map_id');
        $uncertain = $mapIds === [] ? [] : DB::table('personal_calendar_outbox')->whereIntegerInRaw('map_id', $mapIds)->where('state', 'needs_review')
            ->distinct()->pluck('map_id')->map(fn ($id): int => (int) $id)->all();
        $running = $mapIds === [] ? [] : DB::table('personal_calendar_outbox')->whereIntegerInRaw('map_id', $mapIds)->where('state', 'running')
            ->distinct()->pluck('map_id')->map(fn ($id): int => (int) $id)->all();
        $blocked = $connection !== null && DB::table('personal_calendar_outbox as j')->join('personal_calendar_event_maps as m', 'm.id', '=', 'j.map_id')
            ->where('m.organization_id', $organization->id)->where('m.connection_id', $connection->id)
            ->where('j.state', 'running')->where(fn ($q) => $q->whereNull('j.lease_expires_at')->orWhere('j.lease_expires_at', '<=', now()))->exists();
        $items = [];
        foreach ($occurrences as $id) {
            if (! isset($versions[$id])) {
                continue;
            }
            $version = $versions[$id];
            $map = $maps->get($id);
            $job = $map === null ? null : $latest->get($map->id);
            $sent = $map?->confirmed_version === null ? null : (int) $map->confirmed_version;
            $state = 'not_shared';
            $canShare = false;
            if ($blocked || ($map !== null && in_array((int) $map->id, $uncertain, true))) {
                $state = 'review_needed';
            } elseif ($map !== null && ($connection === null || (int) $map->generation !== $connection->generation
                || ($map->provision_id !== null && (int) $map->provision_id !== $provision?->id)
                || ($map->provision_id === null && ($map->owner_marker !== null || $sent !== null || $map->last_etag !== null)))) {
                $state = 'review_needed';
            } elseif (! $ready) {
                $state = 'unavailable';
            } elseif ($map !== null && $map->event_id !== 'ec'.hash('sha256', implode(':', ['calendar-event-v1', $namespace, $organization->id, $member->id, $id]))) {
                $state = 'review_needed';
            } elseif ($map !== null && in_array((int) $map->id, $running, true)) {
                $state = 'sending';
            } elseif ($job !== null && (int) $job->local_version > $version) {
                $state = 'review_needed';
            } elseif ($sent === $version && $map->last_etag !== null && $job !== null && $job->state === 'delivered') {
                $state = 'sent';
            } elseif ($job !== null && (int) $job->local_version === $version) {
                $state = match ($job->state) {
                    'pending' => 'pending', 'cancelled', 'superseded' => 'cancelled', default => 'review_needed',
                };
                $canShare = $state === 'pending';
            } elseif ($map !== null) {
                $state = 'changed';
                $canShare = true;
            } else {
                $canShare = true;
            }
            $items[] = ['occurrence' => $id, 'version' => $version, 'state' => $state, 'canShare' => $canShare, 'sentVersion' => $sent];
        }

        return ['generation' => $ready && ! $blocked ? $connection->generation : null, 'items' => $items];
    }
}
