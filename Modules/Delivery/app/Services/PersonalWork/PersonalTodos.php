<?php

namespace Modules\Delivery\Services\PersonalWork;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Strategy\PersonalGoalLinks;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PersonalTodos
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit, private readonly PersonalGoalLinks $goals, private readonly PersonalProjectLinks $projects) {}

    public function create(Organization $org, Membership $actor, string $title, ?string $notes, RecurrenceRule $rule, string $timezone, ?string $start = null, ?string $end = null, ?int $contribution = null, ?int $project = null): int
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 180 || ($notes !== null && mb_strlen($notes) > 4000)) {
            throw ValidationException::withMessages(['title' => 'Choose a title and a shorter note.']);
        }
        $this->validateScheduleDate($rule->anchor, $timezone);
        try {
            LocalTodoTiming::resolve($rule->anchor, $timezone, $start, $end);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['time' => 'Choose valid local start and end times.']);
        }

        return DB::transaction(function () use ($org, $actor, $title, $notes, $rule, $timezone, $start, $end, $contribution, $project): int {
            $member = $this->owner($org, $actor, true);
            if ($contribution !== null && ! isset($this->goals->byIds($org, $member, [$contribution])[$contribution])) {
                throw ValidationException::withMessages(['contribution' => 'Choose an available goal.']);
            }
            if ($project !== null && ! isset($this->projects->byIds($org, $member, [$project])[$project])) {
                throw ValidationException::withMessages(['project' => 'Choose an available project.']);
            }
            $now = now();
            $series = DB::table('personal_todo_series')->insertGetId([
                'organization_id' => $org->id, 'owner_membership_id' => $member->id,
                'title' => $title, 'notes' => $notes, 'contribution_id' => $contribution, 'project_id' => $project,
                'anchor_on' => $rule->anchor, 'timezone' => $timezone,
                'start_local' => $start, 'end_local' => $end,
                'rule' => $this->encode($rule),
                'next_scan_on' => $rule->anchor, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->materialize($series, $org->id, now($timezone)->addDays(42)->toDateString());
            $this->audit->record($org, $member, 'personal_todo.created', 'personal_todo_series', $series, []);

            return $series;
        }, 3);
    }

    /** Worker entry point; never receives a user-supplied owner or updates a shared record. */
    public function materialize(int $seriesId, int $organizationId, string $through): int
    {
        return DB::transaction(function () use ($seriesId, $organizationId, $through): int {
            $ownerId = DB::table('personal_todo_series')->where('organization_id', $organizationId)->where('id', $seriesId)->value('owner_membership_id');
            if ($ownerId === null) {
                return 0;
            }
            $owner = Membership::query()->where('organization_id', $organizationId)->whereKey($ownerId)->lockForUpdate()->first();
            if ($owner === null || $owner->status !== 'active' || ! $owner->user()->firstOrFail()->hasVerifiedEmail()) {
                return 0;
            }
            $series = DB::table('personal_todo_series')->where('organization_id', $organizationId)->where('id', $seriesId)->lockForUpdate()->first();
            if ($series === null || $series->archived_at !== null || $series->next_scan_on === null) {
                return 0;
            }
            $through = min($through, now($series->timezone)->addDays(42)->toDateString());
            $from = substr((string) $series->next_scan_on, 0, 10);
            $through = min($through, Carbon::parse($from, 'UTC')->addDays(90)->toDateString());
            if ($from > $through) {
                return 0;
            }
            $ruleData = json_decode($series->rule, true, flags: JSON_THROW_ON_ERROR);
            $rule = new RecurrenceRule(substr((string) $series->anchor_on, 0, 10), $ruleData['frequency'], $ruleData['interval'], $ruleData['weekdays'], $ruleData['month_day'], $ruleData['month_policy'], $ruleData['until'], $ruleData['count']);
            $dates = $rule->dates($from, $through, 100, (int) $series->emitted_count);
            $now = now();
            $existing = DB::table('personal_todo_occurrences')->where('organization_id', $organizationId)->where('series_id', $seriesId)
                ->whereIn('occurrence_on', $dates)->get(['occurrence_on', 'status', 'overridden', 'version'])->keyBy('occurrence_on');
            $rows = [];
            foreach ($dates as $day) {
                $prior = $existing->get($day);
                // A schedule revision may restore an automatically cancelled date,
                // but may never replace a completed, skipped or manually edited item.
                if ($prior !== null && ($prior->overridden || $prior->status !== 'cancelled')) {
                    continue;
                }
                $timing = LocalTodoTiming::resolve($day, $series->timezone, $series->start_local, $series->end_local);
                $rows[] = [
                    'organization_id' => $organizationId, 'owner_membership_id' => $series->owner_membership_id,
                    'series_id' => $seriesId, 'occurrence_on' => $day, 'due_on' => $day,
                    'title' => $series->title, 'notes' => $series->notes,
                    'project_id' => $series->project_id, 'contribution_id' => $series->contribution_id,
                    'timezone' => $series->timezone, 'start_local' => $series->start_local, 'end_local' => $series->end_local,
                    'start_at' => $timing['start_at'], 'end_at' => $timing['end_at'], 'timing_adjusted' => $timing['adjusted'],
                    'series_version' => $series->version, 'version' => $prior === null ? 1 : (int) $prior->version + 1,
                    'status' => 'todo', 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                DB::table('personal_todo_occurrences')->upsert($rows, ['organization_id', 'series_id', 'occurrence_on'], [
                    'due_on', 'title', 'notes', 'project_id', 'contribution_id', 'timezone', 'start_local', 'end_local',
                    'start_at', 'end_at', 'timing_adjusted', 'series_version', 'version', 'status', 'updated_at',
                ]);
            }
            $emitted = (int) $series->emitted_count + count($dates);
            $next = Carbon::parse($through, 'UTC')->addDay()->toDateString();
            if ($rule->frequency === 'once' || ($rule->count !== null && $emitted >= $rule->count) || ($rule->until !== null && $next > $rule->until)) {
                $next = null;
            }
            DB::table('personal_todo_series')->where('organization_id', $organizationId)->where('id', $seriesId)->update(['next_scan_on' => $next, 'emitted_count' => $emitted, 'updated_at' => $now]);

            return count($dates);
        }, 3);
    }

    /** @return array{items:list<array{id:int,title:string,due_on:string,status:string,version:int,timezone:string,startUtc:?string,endUtc:?string,contribution:?array{id:int,label:string},contribution_unavailable:bool,project:?array{id:int,label:string},project_unavailable:bool}>,total:int,page:int,last_page:int} */
    public function list(Organization $org, Membership $actor, string $from, string $through, int $page = 1): array
    {
        $owner = $this->owner($org, $actor);
        try {
            $a = CivilDate::parse($from);
            $b = CivilDate::parse($through);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['range' => 'Choose valid dates.']);
        }
        if ($a > $b || (int) $a->diff($b)->format('%a') > 42) {
            throw ValidationException::withMessages(['range' => 'Choose a range of at most 42 days.']);
        }
        $rows = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)
            ->where('status', '<>', 'cancelled')->whereBetween('due_on', [$from, $through])->orderBy('due_on')->orderBy('id')
            ->paginate(25, ['id', 'title', 'due_on', 'status', 'version', 'contribution_id', 'project_id', 'timezone', 'start_at', 'end_at'], page: max(1, $page));

        return $this->display($org, $owner, $rows);
    }

    /** @param LengthAwarePaginator<int, \stdClass> $rows
     * @return array{items:list<array{id:int,title:string,due_on:string,status:string,version:int,timezone:string,startUtc:?string,endUtc:?string,contribution:?array{id:int,label:string},contribution_unavailable:bool,project:?array{id:int,label:string},project_unavailable:bool}>,total:int,page:int,last_page:int}
     */
    private function display(Organization $org, Membership $owner, LengthAwarePaginator $rows): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter(array_column($rows->items(), 'contribution_id')))));
        $goals = $this->goals->byIds($org, $owner, $ids);
        $projectIds = array_values(array_unique(array_map('intval', array_filter(array_column($rows->items(), 'project_id')))));
        $projects = $this->projects->byIds($org, $owner, $projectIds);
        $items = [];
        foreach ($rows->items() as $row) {
            $id = $row->contribution_id === null ? null : (int) $row->contribution_id;
            $project = $row->project_id === null ? null : (int) $row->project_id;
            $items[] = ['id' => (int) $row->id, 'title' => (string) $row->title, 'due_on' => substr((string) $row->due_on, 0, 10), 'status' => (string) $row->status, 'version' => (int) $row->version, 'timezone' => (string) $row->timezone, 'startUtc' => $row->start_at === null ? null : Carbon::parse((string) $row->start_at, 'UTC')->utc()->toIso8601String(), 'endUtc' => $row->end_at === null ? null : Carbon::parse((string) $row->end_at, 'UTC')->utc()->toIso8601String(), 'contribution' => $id !== null && isset($goals[$id]) ? ['id' => $id, 'label' => $goals[$id]] : null, 'contribution_unavailable' => $id !== null && ! isset($goals[$id]), 'project' => $project !== null && isset($projects[$project]) ? ['id' => $project, 'label' => $projects[$project]] : null, 'project_unavailable' => $project !== null && ! isset($projects[$project])];
        }

        return [
            'items' => $items,
            'total' => $rows->total(), 'page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
        ];
    }

    /** @return array<string,mixed> */
    public function desk(Organization $org, Membership $actor, string $today, string $filter, int $page, ?string $agendaMonth = null): array
    {
        $owner = $this->owner($org, $actor);
        $filter = in_array($filter, ['open', 'today', 'overdue', 'upcoming', 'done', 'all', 'skipped'], true) ? $filter : 'open';
        $query = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id);
        if (in_array($filter, ['done', 'skipped'], true)) {
            $query->where('status', $filter);
        } elseif ($filter === 'all') {
            $query->whereIn('status', ['todo', 'in_progress', 'done']);
        } else {
            $query->whereIn('status', ['todo', 'in_progress']);
            match ($filter) {
                'today' => $query->where('due_on', $today),
                'overdue' => $query->where('due_on', '<', $today),
                'upcoming' => $query->where('due_on', '>', $today),
                default => null,
            };
        }
        $columns = ['id', 'title', 'due_on', 'status', 'version', 'contribution_id', 'project_id', 'timezone', 'start_at', 'end_at'];
        $query->orderBy('due_on')->orderBy('id');
        $rows = (clone $query)->paginate(25, $columns, page: max(1, $page));
        if ($rows->currentPage() > $rows->lastPage()) {
            $rows = $query->paginate(25, $columns, page: $rows->lastPage());
        }

        $result = $this->display($org, $owner, $rows) + ['filter' => $filter];
        if ($agendaMonth === null || preg_match('/\A(?:19[0-9]{2}|20[0-9]{2}|2100)-(?:0[1-9]|1[0-2])\z/', $agendaMonth) !== 1) {
            return $result;
        }
        // The agenda and month projection are independent of the task list filter and pagination.
        $open = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->whereIn('status', ['todo', 'in_progress']);
        $next = (clone $open)->where('due_on', '>=', $today)->orderBy('due_on')->orderBy('id')->limit(5)->get($columns);
        $agenda = $this->display($org, $owner, new LengthAwarePaginator($next, $next->count(), 5, 1))['items'];
        $first = Carbon::parse($agendaMonth.'-01', 'UTC')->startOfMonth();
        $counts = (clone $open)->whereBetween('due_on', [$first->toDateString(), $first->copy()->endOfMonth()->toDateString()])
            ->selectRaw('due_on, count(*) as total')->groupBy('due_on')->orderBy('due_on')->get()
            ->map(fn (object $row): array => ['date' => substr((string) $row->due_on, 0, 10), 'count' => (int) $row->total])->all();

        return $result + ['agenda' => $agenda, 'agenda_month' => $agendaMonth, 'month_counts' => $counts];
    }

    /** @return array<string,mixed> */
    public function detail(Organization $org, Membership $actor, int $id): array
    {
        $owner = $this->owner($org, $actor);
        $row = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $id)->where('status', '<>', 'cancelled')->first();
        abort_unless($row !== null, 404);

        return ['id' => (int) $row->id, 'title' => $row->title, 'notes' => $row->notes, 'due_on' => substr((string) $row->due_on, 0, 10), 'version' => (int) $row->version, 'status' => $row->status];
    }

    public function setStatus(Organization $org, Membership $actor, int $occurrenceId, int $version, string $status): void
    {
        if (! in_array($status, ['todo', 'in_progress', 'done', 'skipped'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose a valid status.']);
        }
        DB::transaction(function () use ($org, $actor, $occurrenceId, $version, $status): void {
            $owner = $this->owner($org, $actor, true);
            $scope = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $occurrenceId);
            $series = (clone $scope)->value('series_id');
            abort_unless($series !== null, 404);
            DB::table('personal_todo_series')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $series)->lockForUpdate()->firstOrFail();
            $record = (clone $scope)->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            if ((int) $record->version !== $version || $record->status === 'cancelled') {
                throw ValidationException::withMessages(['version' => 'The item changed. Refresh and try again.']);
            }
            $scope->update(['status' => $status, 'completed_at' => $status === 'done' ? ($record->completed_at ?? now()) : null, 'version' => $version + 1, 'overridden' => true, 'updated_at' => now()]);
            $this->audit->record($org, $owner, 'personal_todo.status_changed', 'personal_todo_occurrence', $occurrenceId, []);
        }, 3);
    }

    /** Change one item's civil date and title without changing the series identity. */
    public function editOccurrence(Organization $org, Membership $actor, int $occurrenceId, int $version, string $title, string $dueOn): void
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 180) {
            throw ValidationException::withMessages(['title' => 'Choose a title.']);
        }
        DB::transaction(function () use ($org, $actor, $occurrenceId, $version, $title, $dueOn): void {
            $owner = $this->owner($org, $actor, true);
            $scope = DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $occurrenceId);
            $series = (clone $scope)->value('series_id');
            abort_unless($series !== null, 404);
            DB::table('personal_todo_series')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $series)->lockForUpdate()->firstOrFail();
            $record = (clone $scope)->lockForUpdate()->firstOrFail();
            if ((int) $record->version !== $version || ! in_array($record->status, ['todo', 'in_progress'], true)) {
                throw ValidationException::withMessages(['version' => 'The item changed. Refresh and try again.']);
            }
            $this->validateScheduleDate($dueOn, $record->timezone);
            try {
                $timing = LocalTodoTiming::resolve($dueOn, $record->timezone, $record->start_local, $record->end_local);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['due_on' => 'Choose a valid local date.']);
            }
            $scope->update([
                'title' => $title, 'due_on' => $dueOn, 'start_at' => $timing['start_at'], 'end_at' => $timing['end_at'],
                'timing_adjusted' => $timing['adjusted'], 'overridden' => true, 'version' => $version + 1, 'updated_at' => now(),
            ]);
            $this->audit->record($org, $owner, 'personal_todo.updated', 'personal_todo_occurrence', $occurrenceId, []);
        }, 3);
    }

    /**
     * Reanchor only the future timetable. Completed and manually changed rows
     * retain their original identity. A newly supplied count starts at cutover.
     */
    public function reviseFuture(Organization $org, Membership $actor, int $seriesId, int $version, string $title, ?string $notes, RecurrenceRule $rule): void
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 180 || ($notes !== null && mb_strlen($notes) > 4000)) {
            throw ValidationException::withMessages(['title' => 'Choose a title and shorter note.']);
        }
        DB::transaction(function () use ($org, $actor, $seriesId, $version, $title, $notes, $rule): void {
            $owner = $this->owner($org, $actor, true);
            $query = DB::table('personal_todo_series')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $seriesId);
            $series = (clone $query)->lockForUpdate()->first();
            abort_unless($series !== null, 404);
            $today = now($series->timezone)->toDateString();
            $horizon = now($series->timezone)->addDays(42)->toDateString();
            if ((int) $series->version !== $version || $series->archived_at !== null || $rule->anchor < $today || $rule->anchor > $horizon
                || ($series->next_scan_on !== null && substr((string) $series->next_scan_on, 0, 10) < $rule->anchor)) {
                throw ValidationException::withMessages(['version' => 'Choose a current date after the previous dates have been prepared. Refresh and try again.']);
            }
            // Schedule cancellation is not a user skip; it can be restored if
            // a later revision reintroduces the same date.
            DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('series_id', $seriesId)
                ->where('occurrence_on', '>=', $rule->anchor)->where('overridden', false)->where('status', 'todo')
                ->update(['status' => 'cancelled', 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            $query->update(['title' => $title, 'notes' => $notes, 'anchor_on' => $rule->anchor, 'rule' => $this->encode($rule),
                'next_scan_on' => $rule->anchor, 'emitted_count' => 0, 'version' => $version + 1, 'updated_at' => now()]);
            $this->materialize($seriesId, $org->id, $horizon);
            $this->audit->record($org, $owner, 'personal_todo.series_updated', 'personal_todo_series', $seriesId, []);
        }, 3);
    }

    /** Stop future generated items; retain all user-worked and historical rows. */
    public function stopSeries(Organization $org, Membership $actor, int $seriesId, int $version): void
    {
        DB::transaction(function () use ($org, $actor, $seriesId, $version): void {
            $owner = $this->owner($org, $actor, true);
            $query = DB::table('personal_todo_series')->where('organization_id', $org->id)->where('owner_membership_id', $owner->id)->where('id', $seriesId);
            $series = (clone $query)->lockForUpdate()->first();
            abort_unless($series !== null, 404);
            if ((int) $series->version !== $version || $series->archived_at !== null) {
                throw ValidationException::withMessages(['version' => 'The schedule changed. Refresh and try again.']);
            }
            DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->where('series_id', $seriesId)
                ->where('occurrence_on', '>=', now($series->timezone)->toDateString())->where('overridden', false)->where('status', 'todo')
                ->update(['status' => 'cancelled', 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            $query->update(['archived_at' => now(), 'next_scan_on' => null, 'version' => $version + 1, 'updated_at' => now()]);
            $this->audit->record($org, $owner, 'personal_todo.series_stopped', 'personal_todo_series', $seriesId, []);
        }, 3);
    }

    private function validateScheduleDate(string $day, string $timezone): void
    {
        try {
            LocalTodoTiming::resolve($day, $timezone, null, null);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['due_on' => 'Choose a valid local date.']);
        }
        // Bound only newly created or manually rescheduled tasks, never historic reads or generation catch-up.
        $today = now($timezone);
        if ($day < $today->copy()->subDays(30)->toDateString() || $day > $today->copy()->addDays(366)->toDateString()) {
            throw ValidationException::withMessages(['due_on' => 'Choose a date within thirty days before or one year after today.']);
        }
    }

    private function encode(RecurrenceRule $rule): string
    {
        return json_encode([
            'frequency' => $rule->frequency, 'interval' => $rule->interval, 'weekdays' => $rule->weekdays,
            'month_day' => $rule->monthDay, 'month_policy' => $rule->monthPolicy, 'until' => $rule->until, 'count' => $rule->count,
        ], JSON_THROW_ON_ERROR);
    }

    private function owner(Organization $org, Membership $actor, bool $lock = false): Membership
    {
        $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if ($member === null || $member->user_id !== $actor->user_id || $this->access->activeMembership($member->user()->firstOrFail(), $org)?->id !== $member->id) {
            throw new AuthorizationException;
        }

        return $member;
    }
}
