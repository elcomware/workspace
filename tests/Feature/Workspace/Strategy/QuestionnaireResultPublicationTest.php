<?php

use App\Contracts\Access\ReviewScopeDirectory;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishQuestionnaireResult;
use Modules\Performance\Actions\PublishQuestionnaireScoringPolicy;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\RecordQuestionnaireModerationSnapshot;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Models\QuestionnaireResultPublication;
use Modules\Performance\Services\QuestionnairePublishedResult;
use Modules\Performance\Services\QuestionnaireRecipientDesk;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('publishes only current authorized immutable moderation and appends corrections', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Moderation', 'moderation', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Synthetic reviewer', 'member_id' => $owner->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Moderation test'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '100']],
        'sections' => [
            ['key' => 'delivery', 'axis' => 'performance', 'label' => ['en' => 'Delivery'], 'weight' => '100', 'questions' => [[
                'key' => 'count', 'type' => 'rating', 'label' => ['en' => 'Measure'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric',
                'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher'],
            ]]],
            ['key' => 'growth', 'axis' => 'development', 'label' => ['en' => 'Growth'], 'weight' => '100', 'questions' => [[
                'key' => 'example', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'people', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                'rubric' => [['key' => 'early', 'label' => ['en' => 'Early'], 'score' => '17'], ['key' => 'steady', 'label' => ['en' => 'Steady'], 'score' => '64']],
            ]]],
        ],
    ]);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1);
    $scope = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'individual');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'individual', $scope['fingerprint'], null, ['employee:'.$employee->id => []]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Moderation', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $policies = app(PublishQuestionnaireScoringPolicy::class);
    $policy = $policies->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '66.666667']], [], 'Initial policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class);
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => 1], [], 'Missing'))->toThrow(ValidationException::class);
    $id = app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Private synthetic evidence']]);
    expect(fn () => $moderation->handle($org, $member, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id + 1], ['self' => ['example' => 'steady']], 'Changed'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], [], 'Pending'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'absent']], 'Invalid rubric'))->toThrow(ValidationException::class);
    $otherCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Other cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $otherPolicy = $policies->handle($org, $owner, $otherCycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other cycle policy');
    $otherDefinition = $version->definition;
    $otherDefinition['name'] = ['en' => 'Other template'];
    $otherDraft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $otherDefinition);
    $otherVersion = app(PublishReviewTemplate::class)->handle($org, $owner, $otherDraft->id, 1);
    $otherTemplatePolicy = $policies->handle($org, $owner, $cycle->id, $otherVersion->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other template');
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign moderation', 'foreign-moderation', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => $moderation->handle($org, $owner, $target, $otherPolicy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Wrong cycle'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $moderation->handle($foreign, $foreignOwner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Foreign target'))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'bad'.chr(0).'reason'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 0);
    $first = $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'early']], 'Initial evidence review');
    expect($first->scoring['grade'])->toBe('base')
        ->and($first->scoring['result']['axes']['performance']['score'])->toBe('66.666667')
        ->and($first->scoring['result']['exactAxes']['performance'])->toBe('200/3')
        ->and($first->scoring['result']['axes']['development']['score'])->toBe('17.000000')
        ->and($first->evidence['seats']['self']['submission'])->toBe($id)
        ->and(json_encode([$first->scoring, $first->evidence], JSON_THROW_ON_ERROR))->not->toContain('Private synthetic evidence');
    $forged = (array) DB::table('questionnaire_moderation_snapshots')->where('id', $first->id)->first();
    unset($forged['id']);
    expect(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'cycle_id' => $otherCycle->id, 'policy_id' => $otherPolicy->id, 'version' => 99])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'template_version_id' => $otherVersion->id, 'policy_id' => $otherTemplatePolicy->id, 'version' => 99])))->toThrow(QueryException::class);
    expect(fn () => $policies->handle($org, $owner, $cycle->id, $version->id, $policy->id, [['key' => 'changed', 'minimum' => '0'], ['key' => 'different', 'minimum' => '1']], [], 'Later policy'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 3);
    $second = $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'steady']], 'Corrected rubric');
    expect($second->policy_id)->toBe($policy->id)
        ->and($second->predecessor_id)->toBe($first->id)
        ->and($second->scoring['grade'])->toBe('base')
        ->and($second->scoring['result']['axes']['development']['score'])->toBe('64.000000')
        ->and($first->fresh()->scoring['result']['axes']['development']['score'])->toBe('17.000000');
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'early']], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $first->update(['reason' => 'Rewrite']))->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $publishing = app(PublishQuestionnaireResult::class);
    $reading = app(QuestionnairePublishedResult::class);
    expect(fn () => $reading->show($org, $owner, $target))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $publishing->handle($org, $member, $target, $second->id, null, true, 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $publishing->handle($foreign, $foreignOwner, $target, $second->id, null, true, 'Foreign'))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $publishing->handle($org, $owner, $target, $second->id, null, false, 'Not confirmed'))->toThrow(ValidationException::class)
        ->and(fn () => $publishing->handle($org, $owner, $target, $first->id, null, true, 'Older draft'))->toThrow(ValidationException::class);
    $firstPublication = $publishing->handle($org, $owner, $target, $second->id, null, true, 'Authorized public-to-audience result');
    expect($reading->show($org, $owner, $target)['axes']['development'])->toBe('64.000000')
        ->and($reading->show($org, $owner, $target)['nineBox'])->toBeNull()
        ->and(fn () => $reading->show($org, $member, $target))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $publishing->handle($org, $owner, $target, $second->id, $firstPublication->id, true, 'Duplicate'))->toThrow(ValidationException::class);
    $third = $moderation->handle($org, $owner, $target, $policy->id, $second->id, ['self' => $id], ['self' => ['example' => 'early']], 'Corrected unpublished score');
    expect($reading->show($org, $owner, $target)['axes']['development'])->toBe('64.000000')
        ->and(fn () => $publishing->handle($org, $owner, $target, $third->id, null, true, 'Stale publication'))->toThrow(ValidationException::class);
    $secondPublication = $publishing->handle($org, $owner, $target, $third->id, $firstPublication->id, true, 'Authorized corrected result');
    $projection = $reading->show($org, $owner, $target);
    expect($projection['axes']['development'])->toBe('17.000000')
        ->and($firstPublication->fresh()->result['axes']['development'])->toBe('64.000000')
        ->and($secondPublication->predecessor_id)->toBe($firstPublication->id)
        ->and(json_encode($projection, JSON_THROW_ON_ERROR))->not->toContain('Authorized corrected result', 'digest', 'rubrics', 'submission', 'reviewer')
        ->and(fn () => $firstPublication->delete())->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_result_publications', 2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $desk = app(QuestionnaireRecipientDesk::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $small = $desk->page($org, $owner, null);
        $queries = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($small['items'])->toHaveCount(1)->and($small['items'][0]['version'])->toBe(2)->and($small['next'])->toBeNull();
    for ($pageNumber = 1; $pageNumber <= 25; $pageNumber++) {
        $pageCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Synthetic cursor '.$pageNumber, 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
        $pageLaunch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $pageCycle->id, $roster, $version->id);
        $pageTarget = (int) DB::table('review_questionnaire_targets')->where('launch_id', $pageLaunch)->value('id');
        $pageAssignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $pageTarget)->value('id');
        $pagePolicy = $policies->handle($org, $owner, $pageCycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Synthetic policy');
        $pageSubmission = app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $pageAssignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Synthetic cursor evidence']]);
        $pageModeration = $moderation->handle($org, $owner, $pageTarget, $pagePolicy->id, null, ['self' => $pageSubmission], ['self' => ['example' => 'early']], 'Synthetic moderation');
        $publishing->handle($org, $owner, $pageTarget, $pageModeration->id, null, true, 'Synthetic release');
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $firstPage = $desk->page($org, $owner, null);
        expect(count(DB::getQueryLog()))->toBe($queries);
    } finally {
        DB::disableQueryLog();
    }
    expect($firstPage['items'])->toHaveCount(25)->and($firstPage['next'])->toBe($firstPage['items'][24]['target']);
    $secondPage = $desk->page($org, $owner, $firstPage['next']);
    expect($secondPage['items'])->toHaveCount(1)->and($secondPage['next'])->toBeNull()
        ->and($secondPage['items'][0]['target'])->toBeGreaterThan($firstPage['next']);
    expect($desk->page($org, $member, null)['items'])->toBe([]);
    $this->travelBack();
});

it('restricts released results to frozen subject and lead while their current relation remains valid', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Moderation', 'moderation', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $lead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $newLead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $leadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L1', 'legal_name' => 'Synthetic lead', 'member_id' => $lead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $newLeadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L2', 'legal_name' => 'Synthetic new lead', 'member_id' => $newLead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Synthetic reviewer', 'member_id' => $member->id, 'manager_id' => $leadEmployee->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Moderation test'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '100']],
        'sections' => [
            ['key' => 'delivery', 'axis' => 'performance', 'label' => ['en' => 'Delivery'], 'weight' => '100', 'questions' => [[
                'key' => 'count', 'type' => 'rating', 'label' => ['en' => 'Measure'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric',
                'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher'],
            ]]],
            ['key' => 'growth', 'axis' => 'development', 'label' => ['en' => 'Growth'], 'weight' => '100', 'questions' => [[
                'key' => 'example', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'people', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                'rubric' => [['key' => 'early', 'label' => ['en' => 'Early'], 'score' => '17'], ['key' => 'steady', 'label' => ['en' => 'Steady'], 'score' => '64']],
            ]]],
        ],
    ]);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1);
    $scope = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual', $scope['fingerprint'], null, ['employee:'.$employee->id => []]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Moderation', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $policies = app(PublishQuestionnaireScoringPolicy::class);
    $policy = $policies->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '66.666667']], [], 'Initial policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class);
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => 1], [], 'Missing'))->toThrow(ValidationException::class);
    $id = app(SubmitReviewQuestionnaire::class)->handle($org, $member, $assignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Private synthetic evidence']]);
    expect(fn () => $moderation->handle($org, $member, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id + 1], ['self' => ['example' => 'steady']], 'Changed'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], [], 'Pending'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'absent']], 'Invalid rubric'))->toThrow(ValidationException::class);
    $otherCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Other cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $otherPolicy = $policies->handle($org, $owner, $otherCycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other cycle policy');
    $otherDefinition = $version->definition;
    $otherDefinition['name'] = ['en' => 'Other template'];
    $otherDraft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $otherDefinition);
    $otherVersion = app(PublishReviewTemplate::class)->handle($org, $owner, $otherDraft->id, 1);
    $otherTemplatePolicy = $policies->handle($org, $owner, $cycle->id, $otherVersion->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other template');
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign moderation', 'foreign-moderation', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => $moderation->handle($org, $owner, $target, $otherPolicy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Wrong cycle'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $moderation->handle($foreign, $foreignOwner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Foreign target'))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'bad'.chr(0).'reason'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 0);
    $first = $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'early']], 'Initial evidence review');
    expect($first->scoring['grade'])->toBe('base')
        ->and($first->scoring['result']['axes']['performance']['score'])->toBe('66.666667')
        ->and($first->scoring['result']['exactAxes']['performance'])->toBe('200/3')
        ->and($first->scoring['result']['axes']['development']['score'])->toBe('17.000000')
        ->and($first->evidence['seats']['self']['submission'])->toBe($id)
        ->and(json_encode([$first->scoring, $first->evidence], JSON_THROW_ON_ERROR))->not->toContain('Private synthetic evidence');
    $forged = (array) DB::table('questionnaire_moderation_snapshots')->where('id', $first->id)->first();
    unset($forged['id']);
    expect(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'cycle_id' => $otherCycle->id, 'policy_id' => $otherPolicy->id, 'version' => 99])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'template_version_id' => $otherVersion->id, 'policy_id' => $otherTemplatePolicy->id, 'version' => 99])))->toThrow(QueryException::class);
    expect(fn () => $policies->handle($org, $owner, $cycle->id, $version->id, $policy->id, [['key' => 'changed', 'minimum' => '0'], ['key' => 'different', 'minimum' => '1']], [], 'Later policy'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 3);
    $second = $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'steady']], 'Corrected rubric');
    expect($second->policy_id)->toBe($policy->id)
        ->and($second->predecessor_id)->toBe($first->id)
        ->and($second->scoring['grade'])->toBe('base')
        ->and($second->scoring['result']['axes']['development']['score'])->toBe('64.000000')
        ->and($first->fresh()->scoring['result']['axes']['development']['score'])->toBe('17.000000');
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'early']], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $first->update(['reason' => 'Rewrite']))->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $publish = app(PublishQuestionnaireResult::class);
    $read = app(QuestionnairePublishedResult::class);
    // Legacy target without launch column can use the immutable individual self seat, never the live mapping alone.
    DB::table('review_questionnaire_targets')->where('id', $target)->update(['subject_membership_id_at_launch' => null]);

    $scope = '/work/'.$org->slug.'/performance/questionnaires';
    $resultUrl = $scope.'/results/'.$target;
    $detailUrl = $scope.'/manage/moderation?cycle='.$cycle->id.'&target='.$target;
    $publishUrl = $scope.'/manage/moderation/publish';
    $payload = ['target' => $target, 'moderation' => $second->id, 'previous' => null, 'confirmed' => true, 'reason' => 'Reviewed synthetic result'];
    $this->actingAs($member->user()->firstOrFail())->get($resultUrl)->assertNotFound();
    $this->postJson($publishUrl, $payload)->assertForbidden();
    $this->actingAs($owner->user()->firstOrFail())->get($detailUrl)
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.draft.id', $second->id)->where('detail.publication', null));
    $this->post($publishUrl, $payload, ['Accept' => 'application/json'])->assertStatus(406)->assertSessionMissing('_old_input.reason');
    $this->postJson($publishUrl, [...$payload, 'confirmed' => false])->assertUnprocessable();
    $this->postJson($publishUrl, [...$payload, 'moderation' => $first->id])->assertUnprocessable();
    $this->postJson($publishUrl, $payload)->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['version' => 1]);
    $this->actingAs($member->user()->firstOrFail())->get($resultUrl)
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('performance/questionnaire-result')->where('result.axes.development', '64.000000')
            ->missing('result.reason')->missing('result.evidence')->missing('result.subject_membership_id')->missing('result.audience_membership_id'));
    $this->actingAs($lead->user()->firstOrFail())->get($resultUrl)->assertOk();
    $this->actingAs($newLead->user()->firstOrFail())->get($resultUrl)->assertNotFound();
    $this->actingAs($member->user()->firstOrFail())->get($scope.'/assignments/'.$assignment)
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('resultTarget', $target));
    $issued = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $target)->sole();

    expect($issued->subject_membership_id)->toBe($member->id)
        ->and($issued->audience_membership_id)->toBe($lead->id)
        ->and($read->show($org, $member, $target)['axes']['development'])->toBe('64.000000')
        ->and($read->show($org, $lead, $target)['axes']['development'])->toBe('64.000000')
        ->and(fn () => $read->show($org, $newLead, $target))->toThrow(NotFoundHttpException::class);

    $deskUrl = $scope.'/results';
    $ackUrl = $resultUrl.'/acknowledge';
    $this->actingAs($lead->user()->firstOrFail())->get($deskUrl)
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('performance/questionnaire-results')->has('items', 1)->where('items.0.target', $target));
    $this->postJson($ackUrl, ['version' => 1, 'confirmed' => true])->assertNotFound();
    $this->actingAs($owner->user()->firstOrFail())->postJson($ackUrl, ['version' => 1, 'confirmed' => true])->assertNotFound();
    $this->actingAs($newLead->user()->firstOrFail())->get($deskUrl)
        ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    $this->actingAs($member->user()->firstOrFail())->get($deskUrl)
        ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.target', $target));
    $this->post($ackUrl, ['version' => 1, 'confirmed' => true], ['Accept' => 'application/json'])->assertStatus(406);
    $this->postJson($ackUrl, ['version' => 1, 'confirmed' => false])->assertUnprocessable();
    $this->postJson($ackUrl, ['version' => 1, 'confirmed' => true])->assertOk()->assertExactJson(['acknowledged' => true]);
    $this->postJson($ackUrl, ['version' => 1, 'confirmed' => true])->assertOk();
    $this->assertDatabaseCount('questionnaire_result_acknowledgments', 1);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.questionnaire.result_acknowledged')->count())->toBe(1);

    $this->get($resultUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('result.acknowledged', true)->where('result.canAcknowledge', false));
    $correction = $moderation->handle($org, $owner, $target, $policy->id, $second->id, ['self' => $id], ['self' => ['example' => 'early']], 'Synthetic correction after acknowledgement');
    $this->actingAs($owner->user()->firstOrFail())->postJson($publishUrl, [...$payload, 'moderation' => $correction->id, 'previous' => $issued->id])->assertCreated();
    $corrected = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $target)->where('version', 2)->sole();
    expect(fn () => DB::transaction(fn () => DB::table('questionnaire_result_acknowledgments')->insert(['organization_id' => $org->id, 'target_id' => $target, 'publication_id' => $corrected->id, 'subject_membership_id' => $lead->id, 'acknowledged_at' => now()])))->toThrow(QueryException::class);
    $this->actingAs($member->user()->firstOrFail())->postJson($ackUrl, ['version' => 1, 'confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->get($resultUrl.'?version=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('result.version', 1)->where('result.current', false)->where('result.acknowledged', true)
        ->where('result.axes.development', '64.000000')->where('result.history.0.version', 2)->missing('result.evidence'));
    $this->get($resultUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('result.version', 2)->where('result.canAcknowledge', true)->where('result.acknowledged', false));
    $this->postJson($ackUrl, ['version' => 2, 'confirmed' => true])->assertOk();
    $this->assertDatabaseCount('questionnaire_result_acknowledgments', 2);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.questionnaire.result_acknowledged')->count())->toBe(2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $employee->update(['manager_id' => $newLeadEmployee->id]);
    expect(fn () => $read->show($org, $lead, $target))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $read->show($org, $newLead, $target))->toThrow(NotFoundHttpException::class);
    $this->actingAs($lead->user()->firstOrFail())->get($deskUrl)->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    $this->get($resultUrl.'?version=1')->assertNotFound();
    $this->actingAs($newLead->user()->firstOrFail())->get($deskUrl)->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    $remapped = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $employee->update(['member_id' => $remapped->id]);
    expect(fn () => $read->show($org, $member, $target))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $read->show($org, $remapped, $target))->toThrow(NotFoundHttpException::class)
        ->and($read->show($org, $owner, $target)['axes']['development'])->toBe('17.000000');
    foreach ([$member, $remapped] as $denied) {
        $this->actingAs($denied->user()->firstOrFail())->get($deskUrl)->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
        $this->get($resultUrl.'?version=1')->assertNotFound();
        $this->postJson($ackUrl, ['version' => 2, 'confirmed' => true])->assertNotFound();
    }
    $this->actingAs($foreignOwner->user()->firstOrFail())->get('/work/'.$foreign->slug.'/performance/questionnaires/results')->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    $this->get('/work/'.$foreign->slug.'/performance/questionnaires/results/'.$target)->assertNotFound();
    $this->travelBack();
});

it('releases a collective team result only to its frozen current lead and never assigns a nine-box', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Collective release', 'collective-release', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $lead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $representative = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    Employee::create(['organization_id' => $org->id, 'staff_no' => 'L1', 'legal_name' => 'Lead', 'member_id' => $lead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $rep = Employee::create(['organization_id' => $org->id, 'staff_no' => 'R1', 'legal_name' => 'Representative', 'member_id' => $representative->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'OPS', 'name' => 'Ops', 'lead_id' => $lead->id]);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Delivery', 'lead_id' => $lead->id]);
    $scopeDirectory = app(ReviewScopeDirectory::class);
    expect($scopeDirectory->leadMembershipId($org->id, 'unit', $unit->id, '2026-12-22'))->toBe($lead->id)->and($scopeDirectory->leadMembershipId($org->id, 'unit', $unit->id, '2026-12-21'))->toBeNull();
    foreach ([$lead, $representative] as $member) {
        TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $member->id, 'starts' => '2026-01-01']);
    }
    $template = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Team outcomes'], 'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [['key' => 'outcome', 'type' => 'rating', 'label' => ['en' => 'Outcome'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric', 'numeric_rule' => ['minimum' => '0', 'maximum' => '5', 'direction' => 'higher']]]]],
    ]);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $template->id, 1);
    $preview = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective', $preview['fingerprint'], null, ['team:'.$team->id => ['self_id' => $rep->id]]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $submission = app(SubmitReviewQuestionnaire::class)->handle($org, $representative, $assignment, [['question_key' => 'outcome', 'value' => '4']]);
    $policy = app(PublishQuestionnaireScoringPolicy::class)->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'high', 'minimum' => '70']], [], 'Performance policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class)->handle($org, $owner, $target, $policy->id, null, ['self' => $submission], [], 'Reviewed team evidence');
    $released = app(PublishQuestionnaireResult::class)->handle($org, $owner, $target, $moderation->id, null, true, 'Authorized collective result');
    $read = app(QuestionnairePublishedResult::class);
    expect($released->subject_membership_id)->toBeNull()->and($released->audience_membership_id)->toBe($lead->id)
        ->and($read->show($org, $lead, $target)['axes']['performance'])->toBe('80.000000')
        ->and($read->show($org, $lead, $target)['nineBox'])->toBeNull()
        ->and(fn () => $read->show($org, $representative, $target))->toThrow(NotFoundHttpException::class);
    $desk = '/work/'.$org->slug.'/performance/questionnaires/results';
    $this->actingAs($lead->user()->firstOrFail())->get($desk)->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.target', $target)->where('items.0.kind', 'team'));
    $this->postJson($desk.'/'.$target.'/acknowledge', ['version' => 1, 'confirmed' => true])->assertNotFound();
    $this->actingAs($representative->user()->firstOrFail())->get($desk)->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    $this->postJson($desk.'/'.$target.'/acknowledge', ['version' => 1, 'confirmed' => true])->assertNotFound();
    $team->update(['lead_id' => $representative->id]);
    expect(fn () => $read->show($org, $lead, $target))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $read->show($org, $representative, $target))->toThrow(NotFoundHttpException::class);
    $this->travelBack();
});

it('withholds an individual result when the account was remapped before first publication', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Moderation', 'moderation', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $lead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $newLead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $leadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L1', 'legal_name' => 'Synthetic lead', 'member_id' => $lead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $newLeadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L2', 'legal_name' => 'Synthetic new lead', 'member_id' => $newLead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Synthetic reviewer', 'member_id' => $member->id, 'manager_id' => $leadEmployee->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Moderation test'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '100']],
        'sections' => [
            ['key' => 'delivery', 'axis' => 'performance', 'label' => ['en' => 'Delivery'], 'weight' => '100', 'questions' => [[
                'key' => 'count', 'type' => 'rating', 'label' => ['en' => 'Measure'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric',
                'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher'],
            ]]],
            ['key' => 'growth', 'axis' => 'development', 'label' => ['en' => 'Growth'], 'weight' => '100', 'questions' => [[
                'key' => 'example', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'people', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                'rubric' => [['key' => 'early', 'label' => ['en' => 'Early'], 'score' => '17'], ['key' => 'steady', 'label' => ['en' => 'Steady'], 'score' => '64']],
            ]]],
        ],
    ]);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1);
    $scope = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual', $scope['fingerprint'], null, ['employee:'.$employee->id => []]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Moderation', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $policies = app(PublishQuestionnaireScoringPolicy::class);
    $policy = $policies->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '66.666667']], [], 'Initial policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class);
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => 1], [], 'Missing'))->toThrow(ValidationException::class);
    $id = app(SubmitReviewQuestionnaire::class)->handle($org, $member, $assignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Private synthetic evidence']]);
    expect(fn () => $moderation->handle($org, $member, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id + 1], ['self' => ['example' => 'steady']], 'Changed'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], [], 'Pending'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'absent']], 'Invalid rubric'))->toThrow(ValidationException::class);
    $otherCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Other cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $otherPolicy = $policies->handle($org, $owner, $otherCycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other cycle policy');
    $otherDefinition = $version->definition;
    $otherDefinition['name'] = ['en' => 'Other template'];
    $otherDraft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $otherDefinition);
    $otherVersion = app(PublishReviewTemplate::class)->handle($org, $owner, $otherDraft->id, 1);
    $otherTemplatePolicy = $policies->handle($org, $owner, $cycle->id, $otherVersion->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other template');
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign moderation', 'foreign-moderation', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => $moderation->handle($org, $owner, $target, $otherPolicy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Wrong cycle'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $moderation->handle($foreign, $foreignOwner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'Foreign target'))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'steady']], 'bad'.chr(0).'reason'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 0);
    $first = $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'early']], 'Initial evidence review');
    expect($first->scoring['grade'])->toBe('base')
        ->and($first->scoring['result']['axes']['performance']['score'])->toBe('66.666667')
        ->and($first->scoring['result']['exactAxes']['performance'])->toBe('200/3')
        ->and($first->scoring['result']['axes']['development']['score'])->toBe('17.000000')
        ->and($first->evidence['seats']['self']['submission'])->toBe($id)
        ->and(json_encode([$first->scoring, $first->evidence], JSON_THROW_ON_ERROR))->not->toContain('Private synthetic evidence');
    $forged = (array) DB::table('questionnaire_moderation_snapshots')->where('id', $first->id)->first();
    unset($forged['id']);
    expect(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'cycle_id' => $otherCycle->id, 'policy_id' => $otherPolicy->id, 'version' => 99])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'template_version_id' => $otherVersion->id, 'policy_id' => $otherTemplatePolicy->id, 'version' => 99])))->toThrow(QueryException::class);
    expect(fn () => $policies->handle($org, $owner, $cycle->id, $version->id, $policy->id, [['key' => 'changed', 'minimum' => '0'], ['key' => 'different', 'minimum' => '1']], [], 'Later policy'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 3);
    $second = $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'steady']], 'Corrected rubric');
    expect($second->policy_id)->toBe($policy->id)
        ->and($second->predecessor_id)->toBe($first->id)
        ->and($second->scoring['grade'])->toBe('base')
        ->and($second->scoring['result']['axes']['development']['score'])->toBe('64.000000')
        ->and($first->fresh()->scoring['result']['axes']['development']['score'])->toBe('17.000000');
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'early']], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $first->update(['reason' => 'Rewrite']))->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $replacement = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $employee->update(['member_id' => $replacement->id]);
    $publication = app(PublishQuestionnaireResult::class)->handle($org, $owner, $target, $second->id, null, true, 'Reviewed after account remap');
    $reader = app(QuestionnairePublishedResult::class);
    expect($publication->subject_membership_id)->toBeNull()
        ->and(fn () => $reader->show($org, $replacement, $target))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $reader->show($org, $member, $target))->toThrow(NotFoundHttpException::class)
        ->and($reader->show($org, $owner, $target)['axes']['development'])->toBe('64.000000');
    $this->travelBack();
});

it('binds the subject at launch even when a manager-only questionnaire has no self seat', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Moderation', 'moderation', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $lead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $newLead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $leadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L1', 'legal_name' => 'Synthetic lead', 'member_id' => $lead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $newLeadEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'L2', 'legal_name' => 'Synthetic new lead', 'member_id' => $newLead->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Synthetic reviewer', 'member_id' => $member->id, 'manager_id' => $leadEmployee->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, [
        'schema_version' => 1, 'name' => ['en' => 'Moderation test'],
        'reviewers' => [['role' => 'manager', 'performance' => '100', 'development' => '100']],
        'sections' => [
            ['key' => 'delivery', 'axis' => 'performance', 'label' => ['en' => 'Delivery'], 'weight' => '100', 'questions' => [[
                'key' => 'count', 'type' => 'rating', 'label' => ['en' => 'Measure'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'numeric',
                'numeric_rule' => ['minimum' => '0', 'maximum' => '3', 'direction' => 'higher'],
            ]]],
            ['key' => 'growth', 'axis' => 'development', 'label' => ['en' => 'Growth'], 'weight' => '100', 'questions' => [[
                'key' => 'example', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'people', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
                'rubric' => [['key' => 'early', 'label' => ['en' => 'Early'], 'score' => '17'], ['key' => 'steady', 'label' => ['en' => 'Steady'], 'score' => '64']],
            ]]],
        ],
    ]);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $draft->id, 1);
    $scope = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'individual', $employee->id, false, 'individual', $scope['fingerprint'], null, ['employee:'.$employee->id => ['manager_id' => $leadEmployee->id]]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Moderation', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $policies = app(PublishQuestionnaireScoringPolicy::class);
    $policy = $policies->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '66.666667']], [], 'Initial policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class);
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => 1], [], 'Missing'))->toThrow(ValidationException::class);
    $id = app(SubmitReviewQuestionnaire::class)->handle($org, $lead, $assignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Private synthetic evidence']]);
    expect(fn () => $moderation->handle($org, $member, $target, $policy->id, null, ['manager' => $id], ['manager' => ['example' => 'steady']], 'Denied'))->toThrow(AuthorizationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => $id + 1], ['manager' => ['example' => 'steady']], 'Changed'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => $id], [], 'Pending'))->toThrow(ValidationException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => $id], ['manager' => ['example' => 'absent']], 'Invalid rubric'))->toThrow(ValidationException::class);
    $otherCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Other cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $otherPolicy = $policies->handle($org, $owner, $otherCycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other cycle policy');
    $otherDefinition = $version->definition;
    $otherDefinition['name'] = ['en' => 'Other template'];
    $otherDraft = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $otherDefinition);
    $otherVersion = app(PublishReviewTemplate::class)->handle($org, $owner, $otherDraft->id, 1);
    $otherTemplatePolicy = $policies->handle($org, $owner, $cycle->id, $otherVersion->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '50']], [], 'Other template');
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign moderation', 'foreign-moderation', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => $moderation->handle($org, $owner, $target, $otherPolicy->id, null, ['manager' => $id], ['manager' => ['example' => 'steady']], 'Wrong cycle'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $moderation->handle($foreign, $foreignOwner, $target, $policy->id, null, ['manager' => $id], ['manager' => ['example' => 'steady']], 'Foreign target'))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => $id], ['manager' => ['example' => 'steady']], 'bad'.chr(0).'reason'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 0);
    $first = $moderation->handle($org, $owner, $target, $policy->id, null, ['manager' => $id], ['manager' => ['example' => 'early']], 'Initial evidence review');
    expect($first->scoring['grade'])->toBe('base')
        ->and($first->scoring['result']['axes']['performance']['score'])->toBe('66.666667')
        ->and($first->scoring['result']['exactAxes']['performance'])->toBe('200/3')
        ->and($first->scoring['result']['axes']['development']['score'])->toBe('17.000000')
        ->and($first->evidence['seats']['manager']['submission'])->toBe($id)
        ->and(json_encode([$first->scoring, $first->evidence], JSON_THROW_ON_ERROR))->not->toContain('Private synthetic evidence');
    $forged = (array) DB::table('questionnaire_moderation_snapshots')->where('id', $first->id)->first();
    unset($forged['id']);
    expect(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'cycle_id' => $otherCycle->id, 'policy_id' => $otherPolicy->id, 'version' => 99])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('questionnaire_moderation_snapshots')->insert([...$forged, 'template_version_id' => $otherVersion->id, 'policy_id' => $otherTemplatePolicy->id, 'version' => 99])))->toThrow(QueryException::class);
    expect(fn () => $policies->handle($org, $owner, $cycle->id, $version->id, $policy->id, [['key' => 'changed', 'minimum' => '0'], ['key' => 'different', 'minimum' => '1']], [], 'Later policy'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('questionnaire_scoring_policies', 3);
    $second = $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['manager' => $id], ['manager' => ['example' => 'steady']], 'Corrected rubric');
    expect($second->policy_id)->toBe($policy->id)
        ->and($second->predecessor_id)->toBe($first->id)
        ->and($second->scoring['grade'])->toBe('base')
        ->and($second->scoring['result']['axes']['development']['score'])->toBe('64.000000')
        ->and($first->fresh()->scoring['result']['axes']['development']['score'])->toBe('17.000000');
    expect(fn () => $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['manager' => $id], ['manager' => ['example' => 'early']], 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $first->update(['reason' => 'Rewrite']))->toThrow(LogicException::class);
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 2);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $published = app(PublishQuestionnaireResult::class)->handle($org, $owner, $target, $second->id, null, true, 'Reviewed manager-only assessment');
    $reader = app(QuestionnairePublishedResult::class);
    expect($published->subject_membership_id)->toBe($member->id)
        ->and($reader->show($org, $member, $target)['axes']['development'])->toBe('64.000000')
        ->and($reader->show($org, $lead, $target)['axes']['development'])->toBe('64.000000');
    $this->travelBack();
});
