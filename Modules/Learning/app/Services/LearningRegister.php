<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LearningRegister
{
    /** @return array<string,mixed> */
    public function load(Organization $organization, string $search, string $state, int $page, int $perPage): array
    {
        $base = $this->base($organization);
        $stats = DB::query()->fromSub(clone $base, 'enrolments')->selectRaw("COUNT(*) AS total, SUM(CASE WHEN state = 'active' THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN completion_id IS NOT NULL THEN 1 ELSE 0 END) AS completed, SUM(CASE WHEN state = 'expired' THEN 1 ELSE 0 END) AS expired")->first();
        $filtered = DB::query()->fromSub($base->selectSub(DB::table('learning_progress as p')->selectRaw('COUNT(*)')->whereColumn('p.organization_id', 'g.organization_id')->whereColumn('p.grant_id', 'g.id'), 'completed_lessons'), 'enrolments');
        if ($search !== '') {
            $needle = '%'.mb_strtolower($search).'%';
            $filtered->where(fn ($q) => $q->whereRaw('LOWER(learner) LIKE ?', [$needle])->orWhereRaw('LOWER(course) LIKE ?', [$needle]));
        }
        if ($state !== 'all') {
            $filtered->where('state', $state);
        }
        $list = $filtered->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
        $rows = [];
        foreach ($list->items() as $row) {
            $rows[] = ['id' => (int) $row->id, 'learner' => $row->learner, 'course' => $row->course, 'locale' => $row->locale, 'state' => $row->state, 'completed' => (int) $row->completed_lessons, 'lessons' => (int) $row->lesson_count, 'completionRecorded' => $row->completion_id !== null, 'endsAt' => $row->ends_at];
        }

        return ['stats' => ['total' => (int) ($stats->total ?? 0), 'active' => (int) ($stats->active ?? 0), 'completed' => (int) ($stats->completed ?? 0), 'expired' => (int) ($stats->expired ?? 0)], 'rows' => $rows, 'total' => $list->total(), 'page' => $list->currentPage(), 'perPage' => $list->perPage(), 'search' => $search, 'state' => $state];
    }

    /** Shared tenant-scoped enrolment facts; callers expose only their authorized projection. */
    public function base(Organization $organization): Builder
    {
        $now = now();

        return DB::table('learning_grants as g')
            ->join('learning_offerings as o', fn ($j) => $j->on('g.organization_id', 'o.organization_id')->on('g.offering_id', 'o.id')->on('g.release_id', 'o.release_id'))
            ->join('users as u', 'g.user_id', '=', 'u.id')
            ->leftJoin('learning_completion_records as cr', fn ($j) => $j->on('g.organization_id', 'cr.organization_id')->on('g.id', 'cr.grant_id')->on('g.user_id', 'cr.user_id'))
            ->where('g.organization_id', $organization->id)
            ->select(['g.id', 'g.user_id', 'g.offering_id', 'g.state as stored_state', 'u.email_verified_at', 'o.title as course', 'o.locale', 'o.lesson_count', 'u.name as learner', 'g.starts_at', 'g.ends_at', 'cr.id as completion_id'])
            ->selectRaw("CASE WHEN g.state <> 'active' THEN g.state WHEN g.ends_at IS NOT NULL AND g.ends_at <= ? THEN 'expired' WHEN g.starts_at > ? THEN 'not_started' ELSE 'active' END AS state", [$now, $now]);
    }
}
