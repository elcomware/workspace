<?php

use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Services\QuestionnaireRosterPreview;

it('launches a one-person self questionnaire and distinct company review from the same confirmation', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Scoped questionnaire', 'scoped-questionnaire', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Staff One', 'member_id' => $owner->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $definition = [
        'schema_version' => 1, 'name' => ['en' => 'Self questionnaire'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric', 'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];
    $template = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $definition);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $template->id, 1);
    $preview = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'both');
    $request = ['employee:'.$employee->id => [], 'organization' => ['self_id' => $employee->id]];
    $confirm = app(ConfirmQuestionnaireRoster::class);
    expect(fn () => $confirm->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'both', $preview['fingerprint'], null, ['employee:'.$employee->id => []]))->toThrow(ValidationException::class);
    $proposal = $confirm->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'both', $preview['fingerprint'], null, $request);
    expect($confirm->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'both', $preview['fingerprint'], null, $request))->toBe($proposal);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launcher = app(LaunchReviewQuestionnaire::class);
    $launch = $launcher->handle($org, $owner, $cycle->id, $proposal, $version->id);
    expect($launcher->handle($org, $owner, $cycle->id, $proposal, $version->id))->toBe($launch)
        ->and(DB::table('review_questionnaire_targets')->where('launch_id', $launch)->orderBy('subject_key')->pluck('subject_key')->all())->toBe(['employee:'.$employee->id, 'organization'])
        ->and(DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->count())->toBe(2)
        ->and(DB::table('review_questionnaire_targets')->where('launch_id', $launch)->where('subject_kind', 'organization')->value('employee_id'))->toBeNull();
    // Eligibility can change after a reviewer opened their form or during validation.
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->orderBy('id')->value('id');
    $staff = app(ReviewStaffDirectory::class)->onDate($org->id, '2026-12-22');
    $directory = Mockery::mock(ReviewStaffDirectory::class);
    $directory->shouldReceive('onDate')->with($org->id, '2026-12-22')->andReturn($staff, []);
    app()->instance(ReviewStaffDirectory::class, $directory);
    $answers = [['question_key' => 'narrative', 'value' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Evidence']]]]]]];
    expect(fn () => app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, $answers))->toThrow(AuthorizationException::class)
        ->and(DB::table('review_questionnaire_submissions')->count())->toBe(0);
    $this->travelBack();
});

it('suggests the actual team lead and rejects a changed lead before atomic collective launch', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Team questionnaire', 'team-questionnaire', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $other = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $lead = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Lead', 'member_id' => $owner->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $colleague = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S2', 'legal_name' => 'Colleague', 'member_id' => $other->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'UNIT-B', 'name' => 'Operations', 'lead_id' => $owner->id]);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Delivery', 'lead_id' => $owner->id]);
    foreach ([$owner, $other] as $member) {
        TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $member->id, 'starts' => '2026-01-01']);
    }
    $definition = [
        'schema_version' => 1, 'name' => ['en' => 'Manager questionnaire'],
        'reviewers' => [['role' => 'manager', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric', 'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];

    $template = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $definition);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $template->id, 1);
    $service = app(QuestionnaireRosterPreview::class);
    $preview = $service->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective');
    $key = 'team:'.$team->id;
    expect($preview['targets'][$key]['manager_id'])->toBe($lead->id);
    $confirm = app(ConfirmQuestionnaireRoster::class);
    expect(fn () => $confirm->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective', $preview['fingerprint'], null, [$key => ['manager_id' => $colleague->id]]))->toThrow(ValidationException::class);
    $proposal = $confirm->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective', $preview['fingerprint'], null, [$key => ['manager_id' => $lead->id]]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launcher = app(LaunchReviewQuestionnaire::class);
    $team->update(['lead_id' => $other->id]);
    expect(fn () => $launcher->handle($org, $owner, $cycle->id, $proposal, $version->id))->toThrow(ValidationException::class)
        ->and(DB::table('review_questionnaire_targets')->count())->toBe(0);
    $fresh = $service->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective');
    $newProposal = $confirm->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective', $fresh['fingerprint'], null, [$key => ['manager_id' => $lead->id, 'override_reason' => 'Leadership review confirmed']]);
    $launch = $launcher->handle($org, $owner, $cycle->id, $newProposal, $version->id);
    expect((int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('team_id'))->toBe($team->id)
        ->and((int) DB::table('review_questionnaire_assignments')->value('reviewer_membership_id'))->toBe($owner->id);
    $this->travelBack();
});
