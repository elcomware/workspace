<?php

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
use Modules\Performance\Actions\ReassignQuestionnaireReviewer;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Modules\Performance\Services\QuestionnaireWorkbench;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('reassigns an unused collective seat without losing its history', function (): void {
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
        'schema_version' => 1, 'name' => ['en' => 'Team self questionnaire'],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'narrative', 'type' => 'rich_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric', 'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];

    $template = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $definition);
    $version = app(PublishReviewTemplate::class)->handle($org, $owner, $template->id, 1);
    $service = app(QuestionnaireRosterPreview::class);
    $preview = $service->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective');
    $key = 'team:'.$team->id;

    $proposal = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, '2026-12-22', 'team', $team->id, false, 'collective', $preview['fingerprint'], null, [$key => ['self_id' => $colleague->id]]);
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    $launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $proposal, $version->id);

    $assignment = (int) DB::table('review_questionnaire_assignments')->value('id');
    $action = app(ReassignQuestionnaireReviewer::class);
    $workbench = app(QuestionnaireWorkbench::class);
    expect(fn () => $action->handle($org, $other, $assignment, $version->id, 0, $lead->id, 'Alternate representative'))->toThrow(AuthorizationException::class);
    expect(fn () => $action->handle($org, $owner, $assignment, $version->id + 1, 0, $lead->id, 'Alternate representative'))->toThrow(ValidationException::class);
    expect(fn () => $action->handle($org, $owner, $assignment, $version->id, 0, $lead->id, ' '))->toThrow(ValidationException::class);
    $unverified = User::factory()->unverified()->create();
    $pending = Membership::create(['organization_id' => $org->id, 'user_id' => $unverified->id, 'status' => 'active']);
    $pendingEmployee = Employee::create(['organization_id' => $org->id, 'staff_no' => 'QA-pending', 'legal_name' => 'Unverified member', 'member_id' => $pending->id, 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $pending->id, 'starts' => '2026-01-01']);
    expect(fn () => $action->handle($org, $owner, $assignment, $version->id, 0, $pendingEmployee->id, 'Still unverified'))->toThrow(ValidationException::class)
        ->and(DB::table('review_questionnaire_reassignments')->count())->toBe(0)
        ->and((int) DB::table('review_questionnaire_assignments')->where('id', $assignment)->value('reviewer_membership_id'))->toBe($other->id);
    $event = $action->handle($org, $owner, $assignment, $version->id, 0, $lead->id, ' Alternate representative ');
    $history = DB::table('review_questionnaire_reassignments')->where('id', $event)->first();
    expect((int) $history->from_membership_id)->toBe($other->id)
        ->and((int) $history->to_membership_id)->toBe($owner->id)
        ->and($history->reason)->toBe('Alternate representative')
        ->and($history->role)->toBe('self')
        ->and($workbench->detail($org, $owner, $assignment)['template_version_id'])->toBe($version->id)
        ->and($workbench->assignments($org, $other)['items'])->toBe([]);
    expect(fn () => $workbench->detail($org, $other, $assignment))->toThrow(NotFoundHttpException::class);
    expect(fn () => $action->handle($org, $owner, $assignment, $version->id, 0, $colleague->id, 'Outdated selection'))->toThrow(ValidationException::class);
    $answers = [['question_key' => 'narrative', 'value' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Evidence']]]]]]];
    expect(fn () => app(SubmitReviewQuestionnaire::class)->handle($org, $other, $assignment, $answers))->toThrow(NotFoundHttpException::class);
    app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, $answers);
    expect(fn () => $action->handle($org, $owner, $assignment, $version->id, $event, $colleague->id, 'Too late'))->toThrow(ValidationException::class)
        ->and(DB::table('review_questionnaire_reassignments')->count())->toBe(1);
    $this->travelBack();
});
