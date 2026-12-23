<?php

namespace Modules\Performance\Services;

use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Performance\Support\QuestionnaireReviewerAccess;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

final class QuestionnaireReassignmentWorkspace
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly ReviewStaffDirectory $staff, private readonly QuestionnaireReviewerAccess $access) {}

    /** @return array{items:list<array<string,mixed>>,next:?int} */
    public function list(Organization $org, Membership $actor, int $cycle, int $after): array
    {
        $this->authorizer->manager($org, $actor);
        abort_unless(DB::table('review_cycles')->where('organization_id', $org->id)->where('id', $cycle)->where('workflow', 'questionnaire')->exists(), 404);
        $rows = $this->seats($org)->where('t.cycle_id', $cycle)->where('a.id', '>', $after)->orderBy('a.id')->limit(26)->get();
        $items = [];
        foreach ($rows->take(25) as $row) {
            $items[] = $this->seat($org, $row);
        }

        return ['items' => $items, 'next' => $rows->count() > 25 ? (int) $rows->get(24)->assignment_id : null];
    }

    /** @return array<string,mixed> */
    public function detail(Organization $org, Membership $actor, int $id, string $find): array
    {
        $this->authorizer->manager($org, $actor);
        $row = $this->seats($org)->where('a.id', $id)->first();
        abort_if($row === null, 404);
        $seat = $this->seat($org, $row);
        $events = DB::table('review_questionnaire_reassignments as h')
            ->join('employees as old', fn ($j) => $j->on('old.organization_id', 'h.organization_id')->on('old.id', 'h.from_employee_id'))
            ->join('employees as new', fn ($j) => $j->on('new.organization_id', 'h.organization_id')->on('new.id', 'h.to_employee_id'))
            ->where('h.organization_id', $org->id)->where('h.assignment_id', $id)->orderByDesc('h.id')->limit(20)
            ->get(['h.id', 'h.changed_at', 'h.reason', 'old.legal_name as from_name', 'new.legal_name as to_name']);
        $choices = [];
        if ($seat['can_reassign']) {
            $date = now()->toDateString();
            $scope = $this->access->scope($org, $date);
            $people = $this->staff->onDate($org->id, $date);
            $excluded = DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('target_id', (int) $row->target_id)->pluck('reviewer_membership_id')->map(static fn ($member): int => (int) $member)->all();
            foreach ($people as $person) {
                if ($row->employee_id !== null && $person->employeeId === (int) $row->employee_id && $person->membershipId !== null) {
                    $excluded[] = $person->membershipId;
                }
            }
            $members = Membership::query()->where('organization_id', $org->id)->where('status', 'active')
                ->whereIntegerInRaw('id', $scope->activeMembershipIds)->with('user')->get()->keyBy('id');
            foreach ($people as $person) {
                $member = $person->membershipId === null ? null : $members->get($person->membershipId);
                if ($member === null || ! $member->user?->hasVerifiedEmail() || in_array($member->id, $excluded, true)
                    || ($row->employee_id !== null && $person->employeeId === (int) $row->employee_id) || ($find !== '' && mb_stripos($person->name, $find) === false)) {
                    continue;
                }
                if ($this->access->canRepresent($member, $person, $row, $scope)) {
                    $choices[] = ['id' => $person->employeeId, 'name' => $person->name];
                }
            }
            usort($choices, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
        }

        return $seat + ['revision' => (int) ($events->first()->id ?? 0), 'history' => $events->all(), 'candidates' => array_slice($choices, 0, 100), 'more_candidates' => count($choices) > 100];
    }

    private function seats(Organization $org): Builder
    {
        return DB::table('review_questionnaire_assignments as a')
            ->join('review_questionnaire_targets as t', fn ($j) => $j->on('t.organization_id', 'a.organization_id')->on('t.id', 'a.target_id'))
            ->join('review_questionnaire_launches as l', fn ($j) => $j->on('l.organization_id', 't.organization_id')->on('l.id', 't.launch_id')->on('l.cycle_id', 't.cycle_id'))
            ->join('review_roster_proposals as r', fn ($j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
            ->join('review_cycles as c', fn ($j) => $j->on('c.organization_id', 't.organization_id')->on('c.id', 't.cycle_id'))
            ->join('employees as reviewer', fn ($j) => $j->on('reviewer.organization_id', 'a.organization_id')->on('reviewer.id', 'a.reviewer_employee_id'))
            ->leftJoin('employees as person', fn ($j) => $j->on('person.organization_id', 't.organization_id')->on('person.id', 't.employee_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 't.organization_id')->on('team.id', 't.team_id'))
            ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 't.organization_id')->on('unit.id', 't.unit_id'))
            ->leftJoin('review_questionnaire_submissions as s', fn ($j) => $j->on('s.organization_id', 'a.organization_id')->on('s.assignment_id', 'a.id'))
            ->where('a.organization_id', $org->id)->where('c.workflow', 'questionnaire')
            ->select(['a.id as assignment_id', 'a.target_id', 'a.role', 't.cycle_id', 't.subject_kind', 't.employee_id', 't.team_id', 't.unit_id', 'r.include_descendants', 'c.status', 'c.starts', 'c.ends',
                'l.template_version_id', 's.id as submission_id', 'reviewer.legal_name as reviewer_name', 'person.legal_name as employee_name', 'team.name as team_name', 'unit.name as unit_name']);
    }

    /** @return array<string,mixed> */
    private function seat(Organization $org, \stdClass $row): array
    {
        $today = now()->toDateString();

        return ['assignment_id' => (int) $row->assignment_id, 'cycle_id' => (int) $row->cycle_id, 'version_id' => (int) $row->template_version_id, 'role' => (string) $row->role,
            'reviewer' => (string) $row->reviewer_name, 'subject' => (string) ($row->employee_name ?? $row->team_name ?? $row->unit_name ?? $org->name),
            'submitted' => $row->submission_id !== null,
            'can_reassign' => $row->submission_id === null && $row->status === 'open' && substr((string) $row->starts, 0, 10) <= $today
                && substr((string) $row->ends, 0, 10) >= $today && ! ($row->role === 'self' && $row->subject_kind === 'employee')];
    }
}
