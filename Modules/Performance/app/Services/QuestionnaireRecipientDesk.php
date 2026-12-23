<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class QuestionnaireRecipientDesk
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ReviewStaffDirectory $staff,
        private readonly ReviewScopeDirectory $scopes,
    ) {}

    /** @return array{items:list<array{target:int,label:string,kind:string,version:int,cycle:string,publishedAt:string}>,next:?int} */
    public function page(Organization $org, Membership $actor, ?int $after): array
    {
        $member = $this->active($org, $actor);
        $today = now()->toDateString();
        $subjects = $this->staff->employeeIdsForMember($org->id, $member->id, $today);
        $managed = $this->staff->managedEmployeeIds($org->id, $member->id, $today);
        $teams = $this->scopes->ledIds($org->id, $member->id, 'team');
        $units = $this->scopes->ledIds($org->id, $member->id, 'unit');
        // A later release must not resurrect an older result for a recipient.
        $rows = DB::table('questionnaire_result_publications as p')
            ->join('review_questionnaire_targets as t', fn ($j) => $j->on('t.organization_id', 'p.organization_id')->on('t.id', 'p.target_id'))
            ->join('review_cycles as c', fn ($j) => $j->on('c.organization_id', 't.organization_id')->on('c.id', 't.cycle_id'))
            ->leftJoin('employees as e', fn ($j) => $j->on('e.organization_id', 't.organization_id')->on('e.id', 't.employee_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 't.organization_id')->on('team.id', 't.team_id'))
            ->leftJoin('units as u', fn ($j) => $j->on('u.organization_id', 't.organization_id')->on('u.id', 't.unit_id'))
            ->where('p.organization_id', $org->id)->where('p.target_id', '>', $after ?? 0)
            ->whereNotExists(fn (Builder $newer) => $newer->selectRaw('1')->from('questionnaire_result_publications as newer')
                ->whereColumn('newer.organization_id', 'p.organization_id')->whereColumn('newer.target_id', 'p.target_id')->whereColumn('newer.version', '>', 'p.version'))
            ->where(fn (Builder $q) => $q->where(fn (Builder $self) => $self->where('p.subject_membership_id', $member->id)->where('t.subject_kind', 'employee')->whereIntegerInRaw('t.employee_id', $subjects))
                ->orWhere(fn (Builder $lead) => $lead->where('p.audience_membership_id', $member->id)
                    ->where(fn (Builder $scope) => $scope
                        ->where(fn (Builder $employee) => $employee->where('t.subject_kind', 'employee')->whereIntegerInRaw('t.employee_id', $managed))
                        ->orWhere(fn (Builder $team) => $team->where('t.subject_kind', 'team')->whereIntegerInRaw('t.team_id', $teams))
                        ->orWhere(fn (Builder $unit) => $unit->where('t.subject_kind', 'unit')->whereIntegerInRaw('t.unit_id', $units)))))
            ->orderBy('p.target_id')->limit(26)
            ->get(['p.target_id', 'p.version', 'p.published_at', 'c.name as cycle', 't.subject_kind', 'e.legal_name as employee', 'team.name as team', 'u.name as unit']);
        $this->active($org, $actor);
        $page = $rows->take(25);

        return [
            'items' => array_values($page->map(static fn ($row): array => [
                'target' => (int) $row->target_id, 'label' => (string) ($row->employee ?? $row->team ?? $row->unit ?? ''),
                'kind' => (string) $row->subject_kind, 'version' => (int) $row->version,
                'cycle' => (string) $row->cycle, 'publishedAt' => (string) $row->published_at,
            ])->all()),
            'next' => $rows->count() > 25 ? (int) $page->last()->target_id : null,
        ];
    }

    private function active(Organization $org, Membership $actor): Membership
    {
        $user = $actor->user()->firstOrFail();
        $member = $this->access->activeMembership($user, $org);
        abort_unless($user->hasVerifiedEmail() && $member !== null && $member->id === $actor->id, 404);

        return $member;
    }
}
