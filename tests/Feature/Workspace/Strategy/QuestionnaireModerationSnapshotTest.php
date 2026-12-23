<?php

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
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishQuestionnaireScoringPolicy;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\RecordQuestionnaireModerationSnapshot;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('pins exact evidence and policy and never rounds a score up to a grade', function (): void {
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

    $base = '/work/moderation/performance/questionnaires/manage/moderation';
    $desk = $base.'?cycle='.$cycle->id.'&target='.$target;
    $this->actingAs($member->user()->firstOrFail())->get($desk)->assertForbidden();
    $this->postJson($base.'/record', ['target' => $target])->assertForbidden();
    $this->actingAs($foreignOwner->user()->firstOrFail())->get($desk)->assertNotFound();
    $this->actingAs($owner->user()->firstOrFail())->get($desk)
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('performance/questionnaire-moderation')
            ->where('detail.frozen', true)
            ->where('detail.policy.id', $policy->id)
            ->where('detail.reviews.0.role', 'self')
            ->where('detail.reviews.0.evidence.1.value', 'Private synthetic evidence')
            ->where('detail.draft.grade', 'base')
            ->where('detail.draft.axes.performance.score', '66.666667')
            ->missing('detail.reviews.0.reviewer_membership_id')
            ->missing('detail.draft.exactAxes')
            ->missing('detail.draft.evidence')
            ->missing('detail.draft.reason'));
    $this->post($base.'/record', ['target' => $target, 'reason' => 'Unflashed confidential text'], ['Accept' => 'application/json'])
        ->assertStatus(406)->assertSessionMissing('_old_input.reason');
    $this->postJson($base.'/policy', [
        'cycle' => $cycle->id, 'template' => $version->id, 'previous' => $policy->id,
        'bands' => [['key' => 'base', 'minimum' => '0'], ['key' => 'new', 'minimum' => '30']],
        'thresholds' => [], 'reason' => 'Attempt to change frozen policy',
    ])->assertUnprocessable()->assertJsonValidationErrors('gradeBands');
    $correction = $this->postJson($base.'/record', [
        'target' => $target, 'policy' => $policy->id, 'previous' => $second->id,
        'submissions' => ['self' => $id], 'rubrics' => ['self' => ['example' => 'early']], 'reason' => 'Synthetic correction via desk',
    ])->assertCreated();
    $this->get($desk)->assertInertia(fn (AssertableInertia $page) => $page
        ->component('performance/questionnaire-moderation')
        ->where('detail.draft.id', $correction->json('id'))
        ->where('detail.draft.axes.development.score', '17.000000')
        ->missing('detail.draft.reason'));
    $this->assertDatabaseCount('questionnaire_moderation_snapshots', 3);
    $this->assertDatabaseCount('review_questionnaire_submissions', 1);

    $this->travelBack();
});
