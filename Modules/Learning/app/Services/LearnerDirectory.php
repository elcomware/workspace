<?php

namespace Modules\Learning\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LearnerDirectory
{
    /** @param array<string,string> $filters
     * @return array<string,mixed>
     */
    public function page(User $user, int $page, array $filters): array
    {
        if (! $user->hasVerifiedEmail()) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1];
        }
        $now = now();
        $base = $this->base($user, $filters !== []);
        $list = clone $base;
        $filter = $filters['filter'] ?? 'all';
        $search = $filters['search'] ?? '';
        $locale = $filters['locale'] ?? 'all';
        $sort = $filters['sort'] ?? 'recent';
        if ($filter === 'current') {
            $list->whereNull('cr.id')->where(fn ($q) => $q->where('r.state', 'requested')->orWhere(fn ($q) => $q->where('g.state', 'active')->where(fn ($q) => $q->whereNull('g.ends_at')->orWhere('g.ends_at', '>', $now))));
        } elseif ($filter === 'completed') {
            $list->whereNotNull('cr.id');
        }
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $list->whereRaw("lower(o.title) like ? escape '!'", [$pattern]);
        }
        if ($locale !== 'all') {
            $list->where('o.locale', $locale);
        }
        if ($filters !== []) {
            if ($sort === 'name') {
                $list->orderByRaw('lower(o.title)');
            } elseif ($sort === 'recent') {
                $list->orderByRaw('last_activity DESC NULLS LAST');
            }
        }
        $list->orderByDesc('r.id');
        $rows = $list->paginate($filters === [] ? 12 : 4, ['*'], 'page', $page);
        $result = ['rows' => array_map(fn ($row) => $this->row($row, $now), $rows->items()), 'total' => $rows->total(), 'page' => $rows->currentPage(), 'lastPage' => $rows->lastPage()];
        if ($filters === []) {
            return $result;
        }
        $current = (clone $base)->whereNull('cr.id')->where('g.state', 'active')->where('g.starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('g.ends_at')->orWhere('g.ends_at', '>', $now));
        if ($locale !== 'all') {
            $current->where('o.locale', $locale);
        }
        $featured = (clone $current)->orderByRaw('last_activity DESC NULLS LAST')->orderByDesc('r.id')->first();
        $completed = (clone $base)->whereNotNull('cr.id')->orderByDesc('cr.recorded_at')->orderByDesc('r.id')->first();
        $expired = (clone $base)->whereNull('cr.id')->where('g.state', 'active')->where('g.ends_at', '<=', $now)->orderByDesc('g.ends_at')->orderByDesc('r.id')->first();
        $stats = (clone $base)->select([])->selectRaw("SUM(CASE WHEN cr.id IS NULL AND g.state='active' AND g.starts_at <= ? AND (g.ends_at IS NULL OR g.ends_at > ?) THEN 1 ELSE 0 END) AS in_progress, COUNT(cr.id) AS completed", [$now, $now])->first();
        $locales = (clone $base)->select('o.locale')->distinct()->orderBy('o.locale')->pluck('o.locale')->all();

        return $result + [
            'filters' => ['filter' => $filter, 'search' => $search, 'locale' => $locale, 'sort' => $sort],
            'locales' => $locales, 'summary' => ['inProgress' => (int) ($stats->in_progress ?? 0), 'completed' => (int) ($stats->completed ?? 0), 'upcoming' => 0],
            'featured' => $featured === null ? null : $this->row($featured, $now), 'completed' => $completed === null ? null : $this->row($completed, $now), 'expired' => $expired === null ? null : $this->row($expired, $now),
        ];
    }

    private function base(User $user, bool $activity): Builder
    {
        $query = DB::table('learning_registrations as r')->join('learning_offerings as o', fn ($join) => $join->on('r.organization_id', 'o.organization_id')->on('r.offering_id', 'o.id'))
            ->leftJoin('learning_grants as g', fn ($join) => $join->on('r.organization_id', 'g.organization_id')->on('r.id', 'g.registration_id')->on('r.user_id', 'g.user_id'))
            ->leftJoin('learning_paid_policies as pp', fn ($join) => $join->on('r.organization_id', 'pp.organization_id')->on('r.offering_id', 'pp.offering_id'))
            ->leftJoin('learning_completion_records as cr', fn ($join) => $join->on('g.organization_id', 'cr.organization_id')->on('g.id', 'cr.grant_id')->on('g.user_id', 'cr.user_id'))
            ->leftJoin('learning_release_covers as cv', fn ($join) => $join->on('o.organization_id', 'cv.organization_id')->on('o.release_id', 'cv.release_id')->on('o.course_node_id', 'cv.node_id')->on('o.locale', 'cv.locale'))
            ->where('r.user_id', $user->id)->select(['r.id', 'r.state as registration_state', 'o.title', 'o.locale', 'o.mode', 'o.public_key', 'o.lesson_count', 'o.course_node_id', 'g.id as grant_id', 'g.state as grant_state', 'g.starts_at', 'g.ends_at', 'cr.id as completion_record_id', 'cr.recorded_at as completion_at', 'pp.id as paid_policy_id', 'cv.asset_id as cover_asset_id'])
            ->selectSub(DB::table('learning_progress as p')->selectRaw('COUNT(*)')->whereColumn('p.organization_id', 'g.organization_id')->whereColumn('p.grant_id', 'g.id'), 'completed_count');
        if ($activity) {
            $query->selectSub(DB::table('learning_progress as p')->selectRaw('MAX(completed_at)')->whereColumn('p.organization_id', 'g.organization_id')->whereColumn('p.grant_id', 'g.id'), 'last_activity');
        }

        return $query;
    }

    /** @return array<string,mixed> */
    private function row(\stdClass $row, CarbonInterface $now): array
    {
        $state = $row->grant_state === null ? $row->registration_state : ($row->grant_state !== 'active' ? $row->grant_state : ($row->ends_at !== null && $now->greaterThanOrEqualTo($row->ends_at) ? 'expired' : ($now->lessThan($row->starts_at) ? 'not_started' : 'active')));

        return ['id' => (int) $row->id, 'title' => $row->title, 'locale' => $row->locale, 'mode' => $row->mode, 'registrationState' => $row->registration_state, 'state' => $state === 'active' && $row->paid_policy_id !== null ? 'payment_check' : $state, 'grantId' => $state === 'active' ? (int) $row->grant_id : null, 'coverUrl' => $state === 'active' && $row->cover_asset_id !== null ? '/portal/learning/'.$row->grant_id.'/cover' : null, 'transcriptGrantId' => $row->grant_id === null ? null : (int) $row->grant_id, 'registrationKey' => $row->public_key, 'courseNodeId' => (int) $row->course_node_id, 'lessonCount' => $row->lesson_count === null ? null : (int) $row->lesson_count, 'completedLessons' => $row->grant_id === null ? null : (int) $row->completed_count, 'startsAt' => $row->starts_at === null ? null : Carbon::parse($row->starts_at)->utc()->toIso8601String(), 'endsAt' => $row->ends_at === null ? null : Carbon::parse($row->ends_at)->utc()->toIso8601String(), 'completionRecordId' => $row->completion_record_id === null ? null : (int) $row->completion_record_id, 'completionAt' => $row->completion_at === null ? null : Carbon::parse($row->completion_at)->utc()->toIso8601String(), 'lastActivity' => ($row->last_activity ?? null) === null ? null : Carbon::parse($row->last_activity)->utc()->toIso8601String()];
    }
}
