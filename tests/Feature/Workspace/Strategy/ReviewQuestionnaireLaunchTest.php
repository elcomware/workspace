<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmReviewRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Services\ReviewRoster;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('launches a confirmed batch exactly once and stores one authorized version-pinned answer per role', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Questionnaire launch', 'questionnaire-launch', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $member = fn () => Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $members = [$owner, $member(), $member()];
    $ordinary = $member();
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $employees = [];
    foreach ($members as $index => $m) {
        $employees[] = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S'.$index, 'legal_name' => 'Staff '.$index, 'member_id' => $m->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    }
    $roster = app(ReviewRoster::class)->preview($org->id, '2026-12-22', 'organization');
    $assignments = [];
    foreach ($employees as $index => $employee) {
        $assignments[] = ['employee_id' => $employee->id, 'manager_id' => $employees[($index + 1) % 3]->id, 'peer_id' => $employees[($index + 2) % 3]->id, 'reason' => 'Confirmed reviewers'];
    }
    $confirm = app(ConfirmReviewRoster::class);
    $proposal = $confirm->handle($org, $owner, '2026-12-22', 'organization', null, false, $roster['fingerprint'], null, $assignments);
    $definition = [
        'schema_version' => 1, 'name' => ['en' => 'Annual questionnaire'],
        'reviewers' => [['role' => 'self', 'performance' => '25', 'development' => '0'], ['role' => 'peer', 'performance' => '25', 'development' => '0'], ['role' => 'manager', 'performance' => '50', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric', 'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];
    $save = app(SaveReviewTemplateDraft::class);
    $publish = app(PublishReviewTemplate::class);
    $template = $save->handle($org, $owner, null, 0, $definition);
    $version = $publish->handle($org, $owner, $template->id, 1);
    $cycles = app(CreateQuestionnaireCycle::class);
    $cycleData = ['name' => 'Cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31'];
    expect(fn () => $cycles->handle($org, $ordinary, $cycleData))->toThrow(AuthorizationException::class);
    $cycle = $cycles->handle($org, $owner, $cycleData);
    expect($cycles->handle($org, $owner, $cycleData)->id)->toBe($cycle->id);
    $launcher = app(LaunchReviewQuestionnaire::class);
    $legacy = ReviewCycle::create(['organization_id' => $org->id, 'name' => 'Legacy cycle', 'year' => 2026, 'starts' => '2026-12-01', 'ends' => '2026-12-31', 'status' => 'open']);
    expect(fn () => $launcher->handle($org, $owner, $legacy->id, $proposal->id, $version->id))->toThrow(ValidationException::class);
    $members[2]->update(['status' => 'suspended']);
    expect(fn () => $launcher->handle($org, $owner, $cycle->id, $proposal->id, $version->id))->toThrow(ValidationException::class)
        ->and(DB::table('review_questionnaire_launches')->count())->toBe(0);
    $members[2]->update(['status' => 'active']);

    expect(fn () => $launcher->handle($org, $ordinary, $cycle->id, $proposal->id, $version->id))->toThrow(AuthorizationException::class);
    $id = $launcher->handle($org, $owner, $cycle->id, $proposal->id, $version->id);
    expect($launcher->handle($org, $owner, $cycle->id, $proposal->id, $version->id))->toBe($id)
        ->and(DB::table('review_questionnaire_targets')->where('launch_id', $id)->count())->toBe(3)
        ->and(DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->count())->toBe(9);
    $target = DB::table('review_questionnaire_targets')->where('launch_id', $id)->where('employee_id', $employees[1]->id)->sole();
    $self = DB::table('review_questionnaire_assignments')->where('target_id', $target->id)->where('role', 'self')->sole();
    expect((int) $self->reviewer_membership_id)->toBe($members[1]->id)->and((float) $self->performance_weight)->toBe(25.0);
    $secondDefinition = $definition;
    $secondDefinition['sections'][0]['questions'][0]['key'] = 'new-narrative';
    $save->handle($org, $owner, $template->id, 2, $secondDefinition);
    $second = $publish->handle($org, $owner, $template->id, 3);
    expect(fn () => $launcher->handle($org, $owner, $cycle->id, $proposal->id, $second->id))->toThrow(ValidationException::class);
    $assignments[0]['reason'] = 'Reconfirmed';
    $reconfirmed = $confirm->handle($org, $owner, '2026-12-22', 'organization', null, false, $roster['fingerprint'], $proposal->id, $assignments);
    expect(fn () => $launcher->handle($org, $owner, $cycle->id, $reconfirmed->id, $version->id))->toThrow(ValidationException::class)
        ->and(DB::table('review_questionnaire_launches')->count())->toBe(1);
    $submit = app(SubmitReviewQuestionnaire::class);
    $answers = [['question_key' => 'narrative', 'value' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Private evidence']]]]]]];
    expect(fn () => $submit->handle($org, $ordinary, (int) $self->id, $answers))->toThrow(HttpException::class);
    expect(fn () => $submit->handle($org, $members[1], (int) $self->id, []))->toThrow(ValidationException::class);
    $members[1]->update(['status' => 'suspended']);
    expect(fn () => $submit->handle($org, $members[1], (int) $self->id, $answers))->toThrow(AuthorizationException::class);
    $members[1]->update(['status' => 'active']);

    $submission = $submit->handle($org, $members[1], (int) $self->id, $answers);
    expect(DB::table('review_questionnaire_submissions')->where('id', $submission)->exists())->toBeTrue();
    $audit = DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.questionnaire.submitted')->where('record_id', $submission)->value('changes');
    expect((string) $audit)->not->toContain('Private evidence');
    expect(fn () => $submit->handle($org, $members[1], (int) $self->id, $answers))->toThrow(ValidationException::class);
    $cycle->update(['status' => 'closed']);
    $other = DB::table('review_questionnaire_assignments')->where('target_id', $target->id)->where('role', 'manager')->sole();
    expect(fn () => $submit->handle($org, $members[2], (int) $other->id, $answers))->toThrow(ValidationException::class);
    expect(DB::table('review_questionnaire_submissions')->count())->toBe(1);
    $this->travelBack();
});
