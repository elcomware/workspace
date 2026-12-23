<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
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
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Modules\Performance\Services\TalentMatrix;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('counts latest released results only in a bounded exact launched cohort', function (string $thresholdMode): void {
    Carbon::setTestNow(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Moderation', 'moderation', 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $employee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S1', 'legal_name' => 'Synthetic reviewer', 'member_id' => $owner->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $unreleased = Employee::create(['organization_id' => $org->id, 'staff_no' => 'S2', 'legal_name' => 'Second private employee', 'member_id' => $member->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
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
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'organization', null, false, 'individual', $scope['fingerprint'], null, ['employee:'.$employee->id => [], 'employee:'.$unreleased->id => []]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Moderation', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
    $target = (int) DB::table('review_questionnaire_targets')->where('launch_id', $launch)->where('employee_id', $employee->id)->value('id');
    $assignment = (int) DB::table('review_questionnaire_assignments')->where('target_id', $target)->value('id');
    $policies = app(PublishQuestionnaireScoringPolicy::class);
    $pair = ['middle' => '50.000000', 'high' => '80.000000'];
    $thresholds = match ($thresholdMode) {
        'none' => [],
        'partial' => ['performance' => $pair],
        default => ['performance' => $pair, 'development' => $pair],
    };
    $policy = $policies->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'next', 'minimum' => '66.666667']], $thresholds, 'Initial policy');
    $moderation = app(RecordQuestionnaireModerationSnapshot::class);
    $matrix = app(TalentMatrix::class);
    expect($matrix->cohort($org, $owner, $cycle->id, $launch)['counts']['unreleased'])->toBe(2);
    $id = app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, [['question_key' => 'count', 'value' => '2'], ['question_key' => 'example', 'value' => 'Private synthetic evidence']]);
    $first = $moderation->handle($org, $owner, $target, $policy->id, null, ['self' => $id], ['self' => ['example' => 'early']], 'Initial evidence review');
    $publishing = app(PublishQuestionnaireResult::class);
    $publication = $publishing->handle($org, $owner, $target, $first->id, null, true, 'Release');
    $second = $moderation->handle($org, $owner, $target, $policy->id, $first->id, ['self' => $id], ['self' => ['example' => 'steady']], 'Correction');
    $corrected = $publishing->handle($org, $owner, $target, $second->id, $publication->id, true, 'Corrected release');
    $expectedClassified = $thresholdMode === 'both' ? 1 : 0;
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $projection = $matrix->cohort($org, $owner, $cycle->id, $launch);
        $smallQueryCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    if ($thresholdMode === 'both') {
        // Synthetic corruption only: a historical payload must not be classified on a look-alike value.
        foreach ([
            ['method' => 'unexpected-method'],
            ['policyVersion' => (string) $policy->version],
            ['policyVersion' => true],
            ['nineBox' => ['performance' => 'unknown', 'development' => 'high']],
        ] as $invalid) {
            DB::table('questionnaire_result_publications')->where('id', $corrected->id)
                ->update(['result' => json_encode(array_replace($corrected->result, $invalid), JSON_THROW_ON_ERROR)]);
            $unclassified = $matrix->cohort($org, $owner, $cycle->id, $launch)['counts'];
            expect($unclassified['released'])->toBe(1)
                ->and($unclassified['classified'])->toBe(0)
                ->and($unclassified['unclassified'])->toBe(1);
        }
    }
    expect($projection['counts']['targets'])->toBe(2)
        ->and($projection['counts']['released'])->toBe(1)
        ->and($projection['counts']['unreleased'])->toBe(1)
        ->and($projection['counts']['classified'])->toBe($expectedClassified)
        ->and($projection['counts']['unclassified'])->toBe(1 - $expectedClassified)
        ->and($projection['counts']['policies'][0]['thresholds'])->toBe(['performance' => $thresholds['performance'] ?? null, 'development' => $thresholds['development'] ?? null])
        ->and(json_encode($projection, JSON_THROW_ON_ERROR))->not->toContain('Private synthetic evidence', 'Synthetic reviewer', 'Second private employee', 'Corrected release')
        ->and(fn () => $matrix->cohort($org, $member, $cycle->id, $launch))->toThrow(AuthorizationException::class);
    expect($projection['counts']['policies'][0]['cells']['middle']['middle'])->toBe($expectedClassified);
    if ($thresholdMode === 'none') {
        $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other matrix', 'other-matrix', 'XOF');
        $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
        expect(fn () => $matrix->cohort($foreign, $foreignOwner, $cycle->id, $launch))->toThrow(ModelNotFoundException::class);
        expect(fn () => $matrix->cohort($org, $owner, $cycle->id, $launch + 900000))->toThrow(NotFoundHttpException::class);

        // Deliberately enlarged synthetic launched target rows to exercise the server's hard bound.
        // No real records, assignments, or evaluations are created.
        $batch = [];
        for ($i = 1; $i <= 499; $i++) {
            $batch[] = ['organization_id' => $org->id, 'staff_no' => 'B-'.$i, 'legal_name' => 'Synthetic bound', 'location_id' => $location->id, 'hired_on' => '2026-01-01'];
        }
        foreach (array_chunk($batch, 100) as $chunk) {
            DB::table('employees')->insert($chunk);
        }
        $ids = DB::table('employees')->where('organization_id', $org->id)->where('staff_no', 'like', 'B-%')->orderBy('id')->pluck('id')->all();
        $targets = array_map(fn ($employeeId) => ['organization_id' => $org->id, 'cycle_id' => $cycle->id, 'launch_id' => $launch, 'subject_kind' => 'employee', 'subject_key' => 'employee:'.$employeeId, 'employee_id' => $employeeId], $ids);
        $extra = array_pop($targets);
        foreach (array_chunk($targets, 100) as $chunk) {
            DB::table('review_questionnaire_targets')->insert($chunk);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $bounded = $matrix->cohort($org, $owner, $cycle->id, $launch);
            expect(count(DB::getQueryLog()))->toBe($smallQueryCount);
        } finally {
            DB::disableQueryLog();
        }
        expect($bounded['counts']['targets'])->toBe(500)->and($bounded['counts']['released'])->toBe(1);
        DB::table('review_questionnaire_targets')->insert($extra);
        expect(fn () => $matrix->cohort($org, $owner, $cycle->id, $launch))->toThrow(ValidationException::class);
    }
    Carbon::setTestNow();
})->with(['none', 'partial', 'both']);
