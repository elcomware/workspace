<?php

namespace Modules\Learning\Services;

use App\Contracts\Calendar\CalendarWindow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningSession;

final readonly class LearningAgenda
{
    public function __construct(private LearnerAccess $access) {}

    /** @return array{entries:list<array<string,mixed>>,truncated:bool} */
    public function load(User $user, CalendarWindow $window, string $timezone): array
    {
        if (! $user->hasVerifiedEmail() || ! in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            return ['entries' => [], 'truncated' => false];
        }
        $start = Carbon::parse($window->first, $timezone)->startOfDay()->utc();
        $end = Carbon::parse($window->last, $timezone)->addDay()->startOfDay()->utc();
        $base = DB::table('learning_grants as g')->join('learning_offerings as o', fn ($j) => $j->on('g.organization_id', 'o.organization_id')->on('g.offering_id', 'o.id')->on('g.release_id', 'o.release_id'))->where('g.user_id', $user->id)->where('g.state', 'active');
        $sessions = (clone $base)->join('learning_sessions as s', fn ($j) => $j->on('g.organization_id', 's.organization_id')->on('g.offering_id', 's.offering_id'))
            ->where('s.starts_at', '>=', $start)->where('s.starts_at', '<', $end)->whereColumn('g.starts_at', '<=', 's.starts_at')->where(fn ($q) => $q->whereNull('g.ends_at')->orWhereColumn('g.ends_at', '>', 's.starts_at'))
            ->orderBy('s.starts_at')->orderBy('s.id')->limit(1001)->get(['s.id', 's.titles', 's.starts_at', 's.ends_at', 's.state', 's.mode', 'g.id as grant_id', 'g.starts_at as grant_starts', 'g.ends_at as grant_ends', 'o.locale', 'o.title as course']);
        $entries = [];
        foreach ($sessions as $row) {
            $titles = json_decode($row->titles, true, 512, JSON_THROW_ON_ERROR);
            $title = $titles[app()->getLocale()] ?? $titles[explode('-', app()->getLocale())[0]] ?? $titles[$row->locale];
            $from = Carbon::parse($row->starts_at)->utc();
            $to = Carbon::parse($row->ends_at)->utc();
            $local = Carbon::parse($row->starts_at)->setTimezone($timezone);
            $canOpen = Carbon::parse($row->grant_starts) <= now() && ($row->grant_ends === null || Carbon::parse($row->grant_ends) > now());
            $entries[] = ['key' => 'learning-'.$row->id.'-'.$row->grant_id, 'kind' => 'learning', 'date' => $local->toDateString(), 'title' => $title, 'course' => $row->course, 'timezone' => $timezone, 'startUtc' => $from->toIso8601String(), 'endUtc' => $to->toIso8601String(), 'href' => $canOpen ? '/portal/learning/'.$row->grant_id.'/sessions/'.$row->id : null, 'status' => $row->state, 'mode' => $row->mode, 'icsHref' => $canOpen && $row->state === 'scheduled' ? '/portal/learning/'.$row->grant_id.'/sessions/'.$row->id.'/ics' : null];
        }
        $attempts = (clone $base)->join('learning_attempts as a', fn ($j) => $j->on('g.organization_id', 'a.organization_id')->on('g.id', 'a.grant_id')->on('g.release_id', 'a.release_id')->on('g.user_id', 'a.user_id'))
            ->join('learning_assessment_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.version_id', 'v.id'))
            ->where('a.state', 'started')->where('a.deadline_at', '>=', $start)->where('a.deadline_at', '<', $end)->whereColumn('g.starts_at', '<=', 'a.deadline_at')->where(fn ($q) => $q->whereNull('g.ends_at')->orWhereColumn('g.ends_at', '>', 'a.deadline_at'))
            ->orderBy('a.deadline_at')->orderBy('a.id')->limit(1001)->get(['a.id', 'a.version_id', 'a.deadline_at', 'a.locale', 'g.id as grant_id', 'o.title as course', 'v.definition']);
        foreach ($attempts as $row) {
            $definition = json_decode($row->definition, true, 512, JSON_THROW_ON_ERROR);
            $at = Carbon::parse($row->deadline_at)->utc();
            $entries[] = ['key' => 'assessment-'.$row->id, 'kind' => 'goal', 'date' => $at->copy()->setTimezone($timezone)->toDateString(), 'title' => $definition['titles'][$row->locale], 'course' => $row->course, 'timezone' => $timezone, 'startUtc' => null, 'endUtc' => null, 'deadlineUtc' => $at->toIso8601String(), 'href' => '/portal/learning/'.$row->grant_id.'/assessments/'.$row->version_id, 'status' => $at < now() ? 'expired' : 'pending', 'mode' => null, 'icsHref' => null];
        }
        usort($entries, fn ($a, $b) => [$a['date'], $a['kind'] === 'learning' ? $a['startUtc'] : $a['deadlineUtc'], $a['key']] <=> [$b['date'], $b['kind'] === 'learning' ? $b['startUtc'] : $b['deadlineUtc'], $b['key']]);

        return ['entries' => array_slice($entries, 0, 1000), 'truncated' => count($entries) > 1000];
    }

    /** @return array{id:int,title:string,startsAt:string,endsAt:string,href:string}|null */
    public function nextForGrant(LearningGrant $grant, string $locale): ?array
    {
        $query = LearningSession::query()->where('organization_id', $grant->organization_id)->where('offering_id', $grant->offering_id)->where('state', 'scheduled')->where('starts_at', '>=', now())->where('starts_at', '>=', $grant->starts_at);
        if ($grant->ends_at !== null) {
            $query->where('starts_at', '<', $grant->ends_at);
        }
        $session = $query->orderBy('starts_at')->orderBy('id')->first();
        if ($session === null) {
            return null;
        }

        return ['id' => $session->id, 'title' => $session->titles[$locale] ?? array_values($session->titles)[0], 'startsAt' => $session->starts_at->toIso8601String(), 'endsAt' => $session->ends_at->toIso8601String(), 'href' => '/portal/learning/'.$grant->id.'/sessions/'.$session->id];
    }

    /** @return array<string,mixed>|null */
    public function session(User $user, int $grantId, int $sessionId): ?array
    {
        $grant = $this->access->active($user, $grantId);
        if ($grant === null) {
            return null;
        }
        $session = LearningSession::query()->where('organization_id', $grant->organization_id)->where('offering_id', $grant->offering_id)->whereKey($sessionId)->first();
        if ($session === null || $grant->starts_at > $session->starts_at || ($grant->ends_at !== null && $grant->ends_at <= $session->starts_at)) {
            return null;
        }
        $title = $session->titles[app()->getLocale()] ?? $session->titles[explode('-', app()->getLocale())[0]] ?? array_values($session->titles)[0];

        return ['id' => $session->id, 'grantId' => $grantId, 'title' => $title, 'state' => $session->state, 'mode' => $session->mode, 'timezone' => $session->timezone, 'startsAt' => $session->starts_at->toIso8601String(), 'endsAt' => $session->ends_at->toIso8601String(), 'location' => $session->state === 'scheduled' ? $session->location : null, 'joinUrl' => $session->state === 'scheduled' ? $session->join_url : null];
    }
}
