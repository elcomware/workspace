<?php

namespace Modules\Learning\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningSession;

final readonly class LearningSessionWorkspace
{
    public function __construct(private FacilitatorAuthority $facilitators) {}

    /** @return array<string,mixed> */
    public function load(Organization $organization, Membership $actor, ?int $offeringId, ?int $sessionId, int $page, int $rosterPage): array
    {
        $manager = $this->facilitators->manages($organization, $actor);
        abort_unless($manager || $this->facilitators->assigned($actor), 403);
        $allowed = LearningOffering::query()->where('organization_id', $organization->id);
        if (! $manager) {
            $allowed->whereIn('id', DB::table('learning_facilitators')->where('organization_id', $organization->id)->where('membership_id', $actor->id)->where('active', true)->select('offering_id'));
        }
        $offering = $offeringId === null ? null : (clone $allowed)->whereKey($offeringId)->firstOrFail();
        $offeringOptions = (clone $allowed)->orderByDesc('id')->limit(50)->get(['id', 'title', 'locale', 'mode'])->toArray();
        $base = LearningSession::query()->where('organization_id', $organization->id)->whereIn('offering_id', (clone $allowed)->select('id'));
        if ($offering !== null) {
            $base->where('offering_id', $offering->id);
        }
        $list = (clone $base)->orderByDesc('starts_at')->orderByDesc('id')->paginate(20, ['id', 'offering_id', 'titles', 'local_day', 'timezone', 'starts_at', 'ends_at', 'mode', 'state', 'revision'], 'page', $page);
        $selected = $sessionId === null ? null : (clone $base)->whereKey($sessionId)->firstOrFail();
        $detail = null;
        if ($selected !== null) {
            $currentOffering = (clone $allowed)->whereKey($selected->offering_id)->firstOrFail();
            $detail = $this->summary($selected) + ['location' => $selected->location, 'joinUrl' => $selected->join_url, 'instructorId' => $selected->instructor_id, 'canMark' => $selected->state === 'scheduled' && $selected->starts_at <= now(), 'canEdit' => $manager && $selected->state === 'scheduled' && $selected->starts_at > now()];
            $offering ??= $currentOffering;
        }
        $roster = ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1];
        if ($selected !== null) {
            $revisions = DB::table('learning_session_attendance')->where('organization_id', $organization->id)->where('session_id', $selected->id)->selectRaw('grant_id, MAX(revision) AS revision')->groupBy('grant_id');
            $rows = DB::table('learning_grants as g')->join('users as u', 'g.user_id', '=', 'u.id')
                ->leftJoinSub($revisions, 'r', 'g.id', '=', 'r.grant_id')
                ->leftJoin('learning_session_attendance as a', fn ($j) => $j->on('g.organization_id', 'a.organization_id')->on('g.id', 'a.grant_id')->on('r.revision', 'a.revision')->where('a.session_id', $selected->id))
                ->where('g.organization_id', $organization->id)->where('g.offering_id', $selected->offering_id)->where('g.starts_at', '<', $selected->ends_at)->where(fn ($q) => $q->whereNull('g.ends_at')->orWhere('g.ends_at', '>', $selected->starts_at))
                ->orderBy('u.name')->orderBy('g.id')->paginate(20, ['g.id', 'u.name', 'g.state as access', 'a.status', 'a.revision'], 'rosterPage', $rosterPage);
            $roster = ['rows' => array_map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'access' => $r->access, 'status' => $r->status, 'revision' => (int) ($r->revision ?? 0)], $rows->items()), 'total' => $rows->total(), 'page' => $rows->currentPage(), 'lastPage' => $rows->lastPage()];
        }
        $locales = [];
        $instructors = [];
        if ($offering !== null) {
            $release = CurriculumRelease::query()->where('organization_id', $organization->id)->whereKey($offering->release_id)->firstOrFail();
            $locales = $release->locales;
            $instructors = DB::table('learning_facilitators as f')->join('memberships as m', fn ($j) => $j->on('f.organization_id', 'm.organization_id')->on('f.membership_id', 'm.id'))->join('users as u', 'm.user_id', '=', 'u.id')->where('f.organization_id', $organization->id)->where('f.offering_id', $offering->id)->where('f.active', true)->where('m.status', 'active')->orderBy('u.name')->limit(100)->get(['m.id', 'u.name'])->all();
        }

        return ['canManage' => $manager, 'offering' => $offering?->only(['id', 'title', 'locale', 'mode', 'state', 'starts_at', 'ends_at']), 'offeringOptions' => $offeringOptions, 'locales' => $locales, 'instructors' => $instructors, 'sessions' => ['rows' => array_map(fn ($row) => $this->summary($row), $list->items()), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()], 'selected' => $detail, 'roster' => $roster];
    }

    /** @return array<string,mixed> */
    private function summary(LearningSession $row): array
    {
        return ['id' => $row->id, 'offeringId' => $row->offering_id, 'titles' => $row->titles, 'day' => $row->local_day->format('Y-m-d'), 'timezone' => $row->timezone, 'start' => $row->starts_at->toIso8601String(), 'end' => $row->ends_at->toIso8601String(), 'localStart' => $row->starts_at->copy()->setTimezone($row->timezone)->format('H:i'), 'localEnd' => $row->ends_at->copy()->setTimezone($row->timezone)->format('H:i'), 'mode' => $row->mode, 'state' => $row->state, 'revision' => $row->revision];
    }
}
