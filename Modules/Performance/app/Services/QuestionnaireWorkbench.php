<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\QuestionnaireReviewerAccess;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Internal, explicitly shaped private data. Never select a submission's answers. */
final class QuestionnaireWorkbench
{
    public function __construct(private readonly AccessControl $access, private readonly ReviewStaffDirectory $staff, private readonly QuestionnaireReviewerAccess $reviewers, private readonly ReviewTemplateAuthorizer $authorizer) {}

    /**
     * Cursor is for scanning only this member's rows; a page can be short after current-eligibility checks.
     *
     * @return array{items:list<array{assignment_id:int,cycle_id:int,subject_kind:string,subject_key:string,role:string,submitted:bool}>,next:?string}
     */
    public function assignments(Organization $org, Membership $actor, ?string $after = null, int $limit = 25): array
    {
        $member = $this->current($org, $actor);
        $limit = max(1, min(50, $limit));
        $candidates = $this->owned($org, $member)->where('a.id', '>', $this->decodeCursor($org, $member, $after))->orderBy('a.id')->limit($limit + 1)->get();
        $date = now()->toDateString();
        $staff = $this->staffFor($org, $member, $date);
        $scope = null;
        $items = [];
        foreach ($candidates->take($limit) as $candidate) {
            $person = $staff[(int) $candidate->reviewer_employee_id] ?? null;
            if ($person === null) {
                continue;
            }
            if ($candidate->role === 'self' && in_array($candidate->subject_kind, ['team', 'unit'], true)
                && ! $this->reviewers->canRepresent($member, $person, $candidate, $scope ??= $this->reviewers->scope($org, $date))) {
                continue;
            }
            $items[] = $this->assignment($candidate);
        }

        return ['items' => $items, 'next' => $candidates->count() > $limit ? Crypt::encryptString(json_encode(['questionnaire-inbox', $org->id, $member->id, (int) $candidates->get($limit - 1)->assignment_id], JSON_THROW_ON_ERROR)) : null];
    }

    /** @return array{assignment_id:int,cycle_id:int,subject_kind:string,subject_key:string,role:string,submitted:bool,template_version_id:int,definition:array<string,mixed>} */
    public function detail(Organization $org, Membership $actor, int $id): array
    {
        $member = $this->current($org, $actor);
        $row = $this->owned($org, $member)->where('a.id', $id)->first();
        abort_if($row === null, 404);
        $date = now()->toDateString();
        $person = $this->staffFor($org, $member, $date)[(int) $row->reviewer_employee_id] ?? null;
        abort_if($person === null, 404);
        if ($row->role === 'self' && in_array($row->subject_kind, ['team', 'unit'], true)) {
            abort_unless($this->reviewers->canRepresent($member, $person, $row, $this->reviewers->scope($org, $date)), 404);
        }
        $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey((int) $row->template_version_id)->firstOrFail();

        return $this->assignment($row) + ['template_version_id' => $version->id, 'definition' => $version->definition];
    }

    /** @return array{items:list<array{launch_id:int,template_version_id:int,targets:int,assigned:int,submitted:int}>,next:?int} */
    public function summary(Organization $org, Membership $actor, int $cycle, ?int $after = null, int $limit = 25): array
    {
        $this->authorizer->manager($org, $actor);
        abort_unless(DB::table('review_cycles')->where('organization_id', $org->id)->where('id', $cycle)->where('workflow', 'questionnaire')->exists(), 404);
        $limit = max(1, min(50, $limit));
        $targets = DB::table('review_questionnaire_targets as t')->whereColumn('t.organization_id', 'l.organization_id')->whereColumn('t.launch_id', 'l.id');
        $assignments = (clone $targets)->join('review_questionnaire_assignments as a', fn ($j) => $j->on('a.organization_id', 't.organization_id')->on('a.target_id', 't.id'));
        $submissions = (clone $assignments)->join('review_questionnaire_submissions as s', fn ($j) => $j->on('s.organization_id', 'a.organization_id')->on('s.assignment_id', 'a.id'));
        $page = DB::table('review_questionnaire_launches as l')->where('l.organization_id', $org->id)->where('l.cycle_id', $cycle)
            ->where('l.id', '>', max(0, $after ?? 0))->orderBy('l.id')->limit($limit + 1)->select(['l.id', 'l.template_version_id'])
            ->selectSub($targets->selectRaw('count(*)'), 'targets')->selectSub($assignments->selectRaw('count(*)'), 'assigned')->selectSub($submissions->selectRaw('count(*)'), 'submitted')->get();

        return ['items' => array_values($page->take($limit)->map(static fn ($row): array => ['launch_id' => (int) $row->id, 'template_version_id' => (int) $row->template_version_id, 'targets' => (int) $row->targets, 'assigned' => (int) $row->assigned, 'submitted' => (int) $row->submitted])->all()), 'next' => $page->count() > $limit ? (int) $page->get($limit - 1)->id : null];
    }

    private function decodeCursor(Organization $org, Membership $member, ?string $cursor): int
    {
        if ($cursor === null) {
            return 0;
        }
        abort_if(strlen($cursor) > 1024, 404);
        try {
            $decoded = json_decode(Crypt::decryptString($cursor), true);
        } catch (DecryptException) {
            abort(404);
        }
        abort_unless(is_array($decoded) && array_is_list($decoded) && count($decoded) === 4 && $decoded[0] === 'questionnaire-inbox'
            && $decoded[1] === $org->id && $decoded[2] === $member->id && is_int($decoded[3]) && $decoded[3] > 0, 404);

        return $decoded[3];
    }

    private function current(Organization $org, Membership $actor): Membership
    {
        $current = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        abort_if($current === null || $current->id !== $actor->id, 404);

        return $current;
    }

    /** @return array<int,ReviewStaffMember> */
    private function staffFor(Organization $org, Membership $member, string $date): array
    {
        $staff = [];
        foreach ($this->staff->onDate($org->id, $date) as $person) {
            if ($person->membershipId === $member->id) {
                $staff[$person->employeeId] = $person;
            }
        }

        return $staff;
    }

    private function owned(Organization $org, Membership $member): Builder
    {
        return DB::table('review_questionnaire_assignments as a')
            ->join('review_questionnaire_targets as t', fn ($j) => $j->on('t.organization_id', 'a.organization_id')->on('t.id', 'a.target_id'))
            ->join('review_questionnaire_launches as l', fn ($j) => $j->on('l.organization_id', 't.organization_id')->on('l.id', 't.launch_id')->on('l.cycle_id', 't.cycle_id'))
            ->join('review_roster_proposals as r', fn ($j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
            ->leftJoin('review_questionnaire_submissions as s', fn ($j) => $j->on('s.organization_id', 'a.organization_id')->on('s.assignment_id', 'a.id')->on('s.submitted_by', 'a.reviewer_membership_id'))
            ->where('a.organization_id', $org->id)->where('a.reviewer_membership_id', $member->id)
            ->select(['a.id as assignment_id', 'a.reviewer_employee_id', 'a.role', 't.cycle_id', 't.subject_kind', 't.subject_key', 't.team_id', 't.unit_id', 'r.include_descendants', 'l.template_version_id', 's.id as submission_id']);
    }

    /** @return array{assignment_id:int,cycle_id:int,subject_kind:string,subject_key:string,role:string,submitted:bool} */
    private function assignment(\stdClass $row): array
    {
        return ['assignment_id' => (int) $row->assignment_id, 'cycle_id' => (int) $row->cycle_id, 'subject_kind' => (string) $row->subject_kind, 'subject_key' => (string) $row->subject_key, 'role' => (string) $row->role, 'submitted' => $row->submission_id !== null];
    }
}
