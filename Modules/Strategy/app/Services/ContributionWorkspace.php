<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Strategy\Models\ContributionCheckin;
use Modules\Strategy\Models\ContributionDefinition;
use Modules\Strategy\Models\StrategicContribution;

/** Scope before pagination or detail retrieval. No private HR data leaves the directory. */
final class ContributionWorkspace
{
    public function __construct(private readonly ContributionScope $scopes) {}

    /** @return array<string,mixed> */
    public function choices(Organization $org, Membership $actor, string $kind, string $scope, ?int $subject, ?int $objective, string $search = '', int $page = 1): array
    {
        [$member, $admin] = $this->scopes->actor($org, $actor);
        $facts = $this->scopes->facts($org->id, now()->toDateString());
        $sets = $this->scopeSets($facts, $member->id);
        $available = [];
        foreach (['unit' => $facts['structure']->units, 'team' => $facts['structure']->teams, 'employee' => $facts['staff']] as $type => $records) {
            $ids = array_merge($sets['owned'][$type], $sets['managed'][$type]);
            if ($type === 'employee') {
                foreach ($sets['teams'] as $employees) {
                    $ids = array_merge($ids, $employees);
                }
            }
            $available[$type] = $admin ? array_keys($records) : array_values(array_unique($ids));
        }
        $scopes = $admin ? ['organization'] : [];
        foreach ($available as $type => $ids) {
            if ($ids !== []) {
                $scopes[] = $type;
            }
        }
        if ($kind === 'scopes') {
            return ['scopes' => $scopes, 'items' => [], 'more' => false];
        }
        abort_unless(in_array($scope, $scopes, true), 403);
        $term = mb_strtolower(trim($search));
        $page = max(1, $page);
        if ($kind === 'subjects') {
            $items = [];
            if ($scope !== 'organization') {
                foreach ($available[$scope] as $id) {
                    $record = match ($scope) {
                        'unit' => $facts['structure']->units[$id],
                        'team' => $facts['structure']->teams[$id],
                        'employee' => $facts['staff'][$id],
                    };
                    if ($term === '' || str_contains(mb_strtolower($record->name), $term)) {
                        $items[] = ['id' => $id, 'label' => $record->name, 'no_account' => $scope === 'employee' && ($facts['staff'][$id]->membershipId ?? null) === null];
                    }
                }
            }
            usort($items, fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

            return ['scopes' => $scopes, 'items' => array_slice($items, ($page - 1) * 25, 25), 'more' => count($items) > $page * 25];
        }
        abort_unless($scope === 'organization' ? $subject === null : in_array($subject, $available[$scope], true), 403);
        $teamOnly = $scope === 'employee' && ! $admin && ! $this->scopes->owns($facts, $scope, $subject, $member->id) && ! $this->scopes->supervises($facts, $scope, $subject, $member->id);
        $actorTeams = [];
        if ($teamOnly) {
            foreach ($sets['teams'] as $teamId => $employees) {
                if (in_array($subject, $employees, true)) {
                    $actorTeams[] = $teamId;
                }
            }
        }
        $ancestors = [];
        $unit = $this->scopes->unit($facts, $scope, $subject);
        while ($unit !== null && ! in_array($unit, $ancestors, true)) {
            $ancestors[] = $unit;
            $unit = $facts['structure']->units[$unit]->parentId ?? null;
        }
        $objectives = DB::table('objectives as o')->join('annual_plans as a', fn ($join) => $join->on('a.id', 'o.annual_plan_id')->on('a.organization_id', 'o.organization_id'))
            ->where('o.organization_id', $org->id)->whereNull('o.archived_at')
            ->where(fn (Builder $q) => $q->where('o.level', 'company')->orWhereIn('a.unit_id', $ancestors));
        if ($teamOnly) {
            $objectives->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('strategic_contributions as own_team')->whereColumn('own_team.organization_id', 'o.organization_id')->whereColumn('own_team.objective_id', 'o.id')->where('own_team.scope', 'team')->whereIn('own_team.team_id', $actorTeams));
        }
        if ($kind === 'objectives') {
            $query = (clone $objectives)->select('o.id', 'o.title as label', 'o.due_on', 'o.pillar')->orderBy('o.title')->orderBy('o.id');
            if ($term !== '') {
                $query->whereRaw('lower(o.title) like ?', ['%'.$term.'%']);
            }
        } else {
            abort_unless($objective !== null && (clone $objectives)->where('o.id', $objective)->exists(), 404);
            if ($kind === 'indicators') {
                $query = DB::table('indicators')->where('organization_id', $org->id)->where('objective_id', $objective)->select('id', 'name as label', 'unit', 'direction')->orderBy('name')->orderBy('id');
                if ($term !== '') {
                    $query->whereRaw('lower(name) like ?', ['%'.$term.'%']);
                }
            } else {
                abort_unless($kind === 'parents', 404);
                if ($scope === 'organization') {
                    return ['scopes' => $scopes, 'items' => [], 'more' => false];
                }
                $teams = [];
                if ($scope === 'employee' && $subject !== null) {
                    foreach ($facts['structure']->teams as $teamId => $team) {
                        if ($this->scopes->contains($facts, 'team', $teamId, $scope, $subject)) {
                            $teams[] = $teamId;
                        }
                    }
                }
                if ($teamOnly) {
                    $teams = array_values(array_intersect($teams, $actorTeams));
                }
                $parentUnits = array_values(array_filter($ancestors, fn (int $unitId) => $scope !== 'unit' || $unitId !== $subject));
                $latest = DB::table('contribution_definitions')->where('organization_id', $org->id)->selectRaw('contribution_id, max(revision) as last_revision')->groupBy('contribution_id');
                $query = DB::table('strategic_contributions as c')->joinSub($latest, 'latest', fn ($join) => $join->on('latest.contribution_id', 'c.id'))->join('contribution_definitions as d', fn ($join) => $join->on('d.organization_id', 'c.organization_id')->on('d.contribution_id', 'c.id')->on('d.revision', 'latest.last_revision'))
                    ->where('c.organization_id', $org->id)->where('c.objective_id', $objective)->where('d.status', 'validated')
                    ->where(function (Builder $q) use ($teamOnly, $parentUnits, $teams): void {
                        if (! $teamOnly) {
                            $q->where('c.scope', 'organization')->orWhere(fn (Builder $p) => $p->where('c.scope', 'unit')->whereIn('c.unit_id', $parentUnits));
                        } $q->orWhere(fn (Builder $p) => $p->where('c.scope', 'team')->whereIn('c.team_id', $teams));
                    })
                    ->select('c.id', 'd.title as label', 'd.starts', 'd.ends', 'c.indicator_id')->orderBy('d.title')->orderBy('c.id');
                if ($term !== '') {
                    $query->whereRaw('lower(d.title) like ?', ['%'.$term.'%']);
                }
            }
        }
        $rows = $query->offset(($page - 1) * 25)->limit(26)->get();

        // Use a fixed 25-row offset, with one extra record for the More signal.
        return ['scopes' => $scopes, 'items' => $rows->take(25)->values()->all(), 'more' => $rows->count() > 25];
    }

    /** @return array<string,mixed> */
    public function read(Organization $organization, Membership $actor, string $view = 'mine', int $page = 1, ?int $open = null, int $historyPage = 1, int $checkinPage = 1, string $search = '', bool $personal = false): array
    {
        [$member, $admin] = $this->scopes->actor($organization, $actor);
        $facts = $this->scopes->facts($organization->id, now()->toDateString());
        $view = ! $personal && in_array($view, ['mine', 'queue', 'all'], true) ? $view : 'mine';
        $sets = $this->scopeSets($facts, $member->id);
        $base = $this->authorized($organization->id, $admin, $sets, $view === 'mine');
        if ($personal) {
            $base->where('c.scope', 'employee')->whereIn('c.employee_id', $sets['owned']['employee']);
            abort_if($open !== null && ! (clone $base)->where('c.id', $open)->exists(), 404);
        }
        $latest = DB::table('contribution_definitions as v')->join('strategic_contributions as goal', fn ($join) => $join->on('goal.organization_id', 'v.organization_id')->on('goal.id', 'v.contribution_id'))
            ->where('v.organization_id', $organization->id)
            ->where(fn (Builder $q) => $q->where('v.status', '<>', 'draft')->orWhere('goal.scope', '<>', 'employee')->orWhere('v.created_by', $member->id)->orWhereIn('goal.employee_id', $sets['owned']['employee']))
            ->selectRaw('v.contribution_id, max(v.revision) as latest_revision')->groupBy('v.contribution_id');
        $list = (clone $base)->joinSub($latest, 'latest', fn ($join) => $join->on('latest.contribution_id', '=', 'c.id'))
            ->join('contribution_definitions as d', fn ($join) => $join->on('d.contribution_id', '=', 'c.id')->on('d.revision', '=', 'latest.latest_revision')->on('d.organization_id', '=', 'c.organization_id'));
        if ($view === 'queue') {
            $list->where(function (Builder $q) use ($organization, $member): void {
                $q->where(fn (Builder $q) => $q->where('d.status', 'submitted')->where('d.submitted_by', '<>', $member->id))
                    ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('contribution_checkins as e')->where('e.organization_id', $organization->id)->whereColumn('e.contribution_id', 'c.id')->where('e.status', 'submitted')->where('e.submitted_by', '<>', $member->id));
            });
            $this->scope($list, $sets, false, true, $admin);
        }
        $search = trim($search);
        if ($search !== '') {
            $list->whereRaw('lower(d.title) like ?', ['%'.mb_strtolower($search).'%']);
        }
        $rows = $list->orderByDesc('c.id')->select(['c.id', 'c.scope', 'c.unit_id', 'c.team_id', 'c.employee_id', 'c.relationship', 'c.parent_id', 'd.id as definition_id', 'd.revision', 'd.title', 'd.pillar', 'd.status', 'd.target', 'd.unit', 'd.measurement_kind', 'd.starts', 'd.ends'])->paginate(25, page: max(1, $page));
        $items = [];
        foreach ($rows->items() as $row) {
            $id = match ($row->scope) {
                'unit' => $row->unit_id,'team' => $row->team_id,'employee' => $row->employee_id,default => null
            };
            $name = match ($row->scope) {
                'unit' => $facts['structure']->units[$id]->name ?? null,'team' => $facts['structure']->teams[$id]->name ?? null,'employee' => $facts['staff'][$id]->name ?? null,default => $organization->name
            };
            $items[] = ['id' => (int) $row->id, 'scope' => $row->scope, 'subject' => $name, 'title' => $row->title, 'pillar' => $row->pillar, 'status' => $row->status, 'revision' => (int) $row->revision, 'definition_id' => (int) $row->definition_id, 'target' => (string) $row->target, 'unit' => $row->unit, 'measurement_kind' => $row->measurement_kind, 'relationship' => $row->relationship, 'starts' => substr((string) $row->starts, 0, 10), 'ends' => substr((string) $row->ends, 0, 10)];
        }
        $detail = $open === null ? null : $this->detail($organization->id, $member->id, $admin, $facts, $sets, $open, $historyPage, $checkinPage);

        $selfSubjects = [];
        foreach ($sets['owned']['employee'] as $employeeId) {
            $selfSubjects[] = ['id' => $employeeId, 'label' => $facts['staff'][$employeeId]->name];
        }

        return ['self_subjects' => $selfSubjects, 'can_review' => $admin || array_filter($sets['managed']) !== [] || $sets['teams'] !== [], 'can_create' => $admin || array_filter($sets['owned']) !== [] || array_filter($sets['managed']) !== [] || $sets['teams'] !== [], 'view' => $view, 'search' => $search, 'items' => $items, 'total' => $rows->total(), 'page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'detail' => $detail];
    }

    /** @param array{owned:array<string,list<int>>,managed:array<string,list<int>>,teams:array<int,list<int>>} $sets */
    private function authorized(int $org, bool $admin, array $sets, bool $mine): Builder
    {
        $query = DB::table('strategic_contributions as c')->where('c.organization_id', $org);
        if (! $admin || $mine) {
            $this->scope($query, $sets, $mine, false, false);
        }

        return $query;
    }

    /**
     * @param  array{structure:ReviewScopeSnapshot,staff:array<int,ReviewStaffMember>}  $facts
     * @return array{owned:array<string,list<int>>,managed:array<string,list<int>>,teams:array<int,list<int>>}
     */
    private function scopeSets(array $facts, int $member): array
    {
        $owned = ['unit' => [], 'team' => [], 'employee' => []];
        $managed = ['unit' => [], 'team' => [], 'employee' => []];
        $teams = [];
        foreach (['unit' => $facts['structure']->units, 'team' => $facts['structure']->teams, 'employee' => $facts['staff']] as $kind => $records) {
            foreach ($records as $id => $record) {
                if ($this->scopes->owns($facts, $kind, $id, $member)) {
                    $owned[$kind][] = $id;
                } elseif ($this->scopes->supervises($facts, $kind, $id, $member)) {
                    $managed[$kind][] = $id;
                }
            }
        }
        $employeesByMembership = [];
        foreach ($facts['staff'] as $id => $employee) {
            if ($employee->membershipId !== null && $employee->membershipId !== $member) {
                $employeesByMembership[$employee->membershipId][] = $id;
            }
        }
        foreach ($owned['team'] as $teamId) {
            $ids = [];
            foreach ($facts['structure']->teams[$teamId]->membershipIds as $membershipId) {
                foreach ($employeesByMembership[$membershipId] ?? [] as $employeeId) {
                    $ids[] = $employeeId;
                }
            }
            if ($ids !== []) {
                $teams[$teamId] = $ids;
            }
        }

        return ['owned' => $owned, 'managed' => $managed, 'teams' => $teams];
    }

    /** @param array{owned:array<string,list<int>>,managed:array<string,list<int>>,teams:array<int,list<int>>} $sets */
    private function scope(Builder $query, array $sets, bool $mine, bool $queue, bool $admin): void
    {
        ['owned' => $owned,'managed' => $managed,'teams' => $teams] = $sets;
        if ($queue && $admin) {
            foreach ($owned as $kind => $ids) {
                if ($ids !== []) {
                    $query->whereNot(fn (Builder $q) => $q->where('c.scope', $kind)->whereIn('c.'.$kind.'_id', $ids));
                }
            }

            return;
        }
        $query->where(function (Builder $q) use ($owned, $managed, $teams, $mine, $queue): void {
            $q->whereRaw('1=0');
            foreach ($owned as $kind => $ids) {
                $allowed = $mine ? $ids : ($queue ? $managed[$kind] : array_merge($ids, $managed[$kind]));
                if ($allowed !== []) {
                    $q->orWhere(fn (Builder $r) => $r->where('c.scope', $kind)->whereIn('c.'.$kind.'_id', $allowed));
                }
            }
            if (! $mine) {
                foreach ($teams as $teamId => $ids) {
                    $q->orWhere(fn (Builder $r) => $r->where('c.scope', 'employee')->whereIn('c.employee_id', $ids)->whereExists(fn (Builder $p) => $p->selectRaw('1')->from('strategic_contributions as p')->whereColumn('p.organization_id', 'c.organization_id')->whereColumn('p.id', 'c.parent_id')->where('p.scope', 'team')->where('p.team_id', $teamId)));
                }
            }
        });
    }

    /**
     * @param  array{structure:ReviewScopeSnapshot,staff:array<int,ReviewStaffMember>}  $facts
     * @param  array{owned:array<string,list<int>>,managed:array<string,list<int>>,teams:array<int,list<int>>}  $sets
     * @return array<string,mixed>
     */
    private function detail(int $org, int $member, bool $admin, array $facts, array $sets, int $id, int $historyPage, int $checkinPage): array
    {
        abort_unless($this->authorized($org, $admin, $sets, false)->where('c.id', $id)->exists(), 404);
        $record = StrategicContribution::query()->where('organization_id', $org)->findOrFail($id);
        $owner = $this->scopes->owns($facts, $record->scope, $record->subjectId(), $member);
        $visible = $record->definitions()->where('organization_id', $org);
        if ($record->scope === 'employee' && ! $owner) {
            $visible->where(fn ($q) => $q->where('status', '<>', 'draft')->orWhere('created_by', $member));
        }
        $version = (clone $visible)->orderByDesc('revision')->firstOrFail();
        $isCurrent = $version->revision === (int) $record->definitions()->where('organization_id', $org)->max('revision');
        $validated = $record->definitions()->where('organization_id', $org)->where('status', 'validated')->orderByDesc('revision')->first();
        $versions = (clone $visible)->orderByDesc('revision')->paginate(25, pageName: 'history_page', page: max(1, $historyPage));
        $parent = $record->parent_id === null ? null : StrategicContribution::query()->where('organization_id', $org)->find($record->parent_id);
        $parentTitle = $parent?->definitions()->where('organization_id', $org)->where('status', 'validated')->orderByDesc('revision')->value('title');
        $supervisor = $admin || $this->scopes->supervises($facts, $record->scope, $record->subjectId(), $member, $parent?->scope === 'team' ? $parent->team_id : null);
        $factsByDate = [now()->toDateString() => $facts];
        $ownsAt = function (string $date) use (&$factsByDate, $org, $record, $member): bool {
            $factsByDate[$date] ??= $this->scopes->facts($org, $date);

            return $this->scopes->owns($factsByDate[$date], $record->scope, $record->subjectId(), $member);
        };
        $entries = ContributionCheckin::query()->where('organization_id', $org)->where('contribution_id', $id)
            ->select('contribution_checkins.*')->selectSub(DB::table('contribution_checkins as period_revision')->selectRaw('max(period_revision.revision)')
            ->whereColumn('period_revision.organization_id', 'contribution_checkins.organization_id')->whereColumn('period_revision.contribution_id', 'contribution_checkins.contribution_id')
            ->whereColumn('period_revision.period_start', 'contribution_checkins.period_start')->whereColumn('period_revision.period_end', 'contribution_checkins.period_end'), 'last_period_revision')
            ->orderByDesc('period_end')->orderByDesc('revision')->paginate(25, pageName: 'checkin_page', page: max(1, $checkinPage));
        $entryDefinitions = $record->definitions()->where('organization_id', $org)->whereIn('id', collect($entries->items())->pluck('definition_id'))->get()->keyBy('id');
        $checkins = [];
        foreach ($entries->items() as $e) {
            $entryDefinition = $entryDefinitions->get($e->definition_id) ?? throw new \LogicException('Missing scoped definition.');
            $checkins[] = ['id' => $e->id, 'definition_id' => $e->definition_id, 'definition' => $this->definitionData($entryDefinition), 'revision' => $e->revision, 'status' => $e->status, 'period_start' => $e->period_start->toDateString(), 'period_end' => $e->period_end->toDateString(), 'observed_on' => $e->observed_on->toDateString(), 'kind' => $e->getAttribute('kind'), 'value' => $e->value, 'numerator' => $e->numerator, 'denominator' => $e->denominator, 'note' => $e->getAttribute('note'), 'reason' => $e->getAttribute('decision_reason'), 'can_correct' => ($owner || $admin) && $e->revision === (int) $e->getAttribute('last_period_revision') && $e->status !== 'submitted', 'can_decide' => $e->status === 'submitted' && $supervisor && ! $owner && $e->submitted_by !== $member && ! $ownsAt($e->observed_on->toDateString())];
        }
        $pendingWindows = [];
        if ($owner || $admin) {
            $windows = DB::table('indicator_source_allocations as a')
                ->join('indicator_source_periods as p', fn ($join) => $join->on('p.organization_id', 'a.organization_id')->on('p.id', 'a.source_period_id'))
                ->where('a.organization_id', $org)->where('a.contribution_id', $id)->whereDate('p.period_end', '<=', now()->toDateString())
                ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('contribution_checkins as e')
                    ->whereColumn('e.organization_id', 'a.organization_id')->whereColumn('e.contribution_id', 'a.contribution_id')
                    ->whereColumn('e.period_start', 'p.period_start')->whereColumn('e.period_end', 'p.period_end'))
                ->orderBy('p.period_end')->orderBy('p.id')->limit(25)->get(['p.id', 'p.period_start', 'p.period_end', 'a.definition_id']);
            $pinnedDefinitions = $record->definitions()->where('organization_id', $org)->whereIn('id', $windows->pluck('definition_id'))->where('status', 'validated')->get()->keyBy('id');
            foreach ($windows as $window) {
                $pinned = $pinnedDefinitions->get((int) $window->definition_id);
                if ($pinned instanceof ContributionDefinition) {
                    $pendingWindows[] = ['id' => (int) $window->id, 'start' => substr((string) $window->period_start, 0, 10), 'end' => substr((string) $window->period_end, 0, 10), 'definition' => $this->definitionData($pinned)];
                }
            }
        }
        $subject = match ($record->scope) {
            'unit' => $facts['structure']->units[$record->unit_id]->name ?? null,
            'team' => $facts['structure']->teams[$record->team_id]->name ?? null,
            'employee' => $facts['staff'][$record->employee_id]->name ?? null,
            default => null,
        };

        $objectiveTitle = DB::table('objectives')->where('organization_id', $org)->where('id', $record->objective_id)->value('title');
        $indicatorName = $record->indicator_id === null ? null : DB::table('indicators')->where('organization_id', $org)->where('objective_id', $record->objective_id)->where('id', $record->indicator_id)->value('name');

        return ['id' => $id, 'scope' => $record->scope, 'subject' => $subject, 'parent_title' => $parentTitle, 'objective_title' => $objectiveTitle, 'indicator_name' => $indicatorName, 'relationship' => $record->relationship] + $this->definitionData($version) + [
            'validated_definition_id' => $validated?->id, 'validated_definition' => $validated === null ? null : $this->definitionData($validated),
            'can_submit' => $isCurrent && $version->status === 'draft' && ($owner || $admin), 'can_revise' => $isCurrent && in_array($version->status, ['draft', 'returned', 'validated'], true) && ($owner || $admin),
            'can_decide' => $version->status === 'submitted' && $supervisor && ! $owner && $version->submitted_by !== $member && ! ($record->scope === 'employee' && $ownsAt($version->starts->toDateString())),
            'can_checkin' => $validated !== null && ($owner || $admin), 'can_personal_todo' => $owner && $isCurrent && $version->status === 'validated' && $record->scope !== 'organization', 'pending_windows' => $pendingWindows,
            'history' => array_map(fn (ContributionDefinition $d) => $this->definitionData($d), $versions->items()), 'history_total' => $versions->total(), 'history_page' => $versions->currentPage(), 'history_last_page' => $versions->lastPage(),
            'checkins' => $checkins, 'checkin_total' => $entries->total(), 'checkin_page' => $entries->currentPage(), 'checkin_last_page' => $entries->lastPage(),
        ];
    }

    /** @return array<string,mixed> */
    private function definitionData(ContributionDefinition $d): array
    {
        return ['definition_id' => $d->id, 'revision' => $d->revision, 'title' => $d->title, 'pillar' => $d->pillar, 'status' => $d->status, 'baseline' => $d->baseline, 'target' => $d->target, 'unit' => $d->unit, 'method' => $d->method, 'direction' => $d->direction, 'reason' => $d->getAttribute('decision_reason'), 'measurement_kind' => $d->measurement_kind, 'starts' => $d->starts->toDateString(), 'ends' => $d->ends->toDateString()];
    }
}
