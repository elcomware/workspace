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
    public function read(Organization $organization, Membership $actor, string $view = 'mine', int $page = 1, ?int $open = null, int $historyPage = 1, int $checkinPage = 1, string $search = ''): array
    {
        [$member, $admin] = $this->scopes->actor($organization, $actor);
        $facts = $this->scopes->facts($organization->id, now()->toDateString());
        $view = in_array($view, ['mine', 'queue', 'all'], true) ? $view : 'mine';
        $sets = $this->scopeSets($facts, $member->id);
        $base = $this->authorized($organization->id, $admin, $sets, $view === 'mine');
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

        return ['view' => $view, 'search' => $search, 'items' => $items, 'total' => $rows->total(), 'page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'detail' => $detail];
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
        $entries = ContributionCheckin::query()->where('organization_id', $org)->where('contribution_id', $id)->orderByDesc('period_end')->orderByDesc('revision')->paginate(25, pageName: 'checkin_page', page: max(1, $checkinPage));
        $entryDefinitions = $record->definitions()->where('organization_id', $org)->whereIn('id', collect($entries->items())->pluck('definition_id'))->get()->keyBy('id');
        $checkins = [];
        foreach ($entries->items() as $e) {
            $entryDefinition = $entryDefinitions->get($e->definition_id) ?? throw new \LogicException('Missing scoped definition.');
            $checkins[] = ['id' => $e->id, 'definition_id' => $e->definition_id, 'definition' => $this->definitionData($entryDefinition), 'revision' => $e->revision, 'status' => $e->status, 'period_start' => $e->period_start->toDateString(), 'period_end' => $e->period_end->toDateString(), 'observed_on' => $e->observed_on->toDateString(), 'kind' => $e->getAttribute('kind'), 'value' => $e->value, 'numerator' => $e->numerator, 'denominator' => $e->denominator, 'note' => $e->getAttribute('note'), 'reason' => $e->getAttribute('decision_reason'), 'can_decide' => $e->status === 'submitted' && $supervisor && ! $owner && $e->submitted_by !== $member && ! $ownsAt($e->observed_on->toDateString())];
        }
        $subject = match ($record->scope) {
            'unit' => $facts['structure']->units[$record->unit_id]->name ?? null,
            'team' => $facts['structure']->teams[$record->team_id]->name ?? null,
            'employee' => $facts['staff'][$record->employee_id]->name ?? null,
            default => null,
        };

        return ['id' => $id, 'scope' => $record->scope, 'subject' => $subject, 'parent_title' => $parentTitle, 'relationship' => $record->relationship] + $this->definitionData($version) + [
            'validated_definition_id' => $validated?->id, 'validated_definition' => $validated === null ? null : $this->definitionData($validated),
            'can_submit' => $isCurrent && $version->status === 'draft' && ($owner || $admin), 'can_revise' => $isCurrent && in_array($version->status, ['draft', 'returned', 'validated'], true) && ($owner || $admin),
            'can_decide' => $version->status === 'submitted' && $supervisor && ! $owner && $version->submitted_by !== $member && ! ($record->scope === 'employee' && $ownsAt($version->starts->toDateString())),
            'can_checkin' => $validated !== null && ($owner || $admin),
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
