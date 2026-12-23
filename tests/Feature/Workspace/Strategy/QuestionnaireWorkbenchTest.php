<?php

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\Access\ReviewUnitScope;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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
use Modules\Performance\Services\QuestionnaireWorkbench;
use Modules\Performance\Support\QuestionnaireReviewerAccess;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('revokes a collective representative on read and again before submission', function (): void {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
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
    $assignment = (int) DB::table('review_questionnaire_assignments')->orderBy('id')->value('id');
    $otherCycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Another cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31']);
    app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $otherCycle->id, $proposal, $version->id);
    $this->withoutVite();
    $base = "/work/{$org->slug}/performance/questionnaires";
    $this->get($base.'/assignments')->assertRedirect(route('login'));
    $this->actingAs($other->user)->get($base.'/manage')->assertForbidden();
    $this->get($base.'/assignments/'.$assignment)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson($base.'/assignments/'.$assignment, ['answers' => 'bad'])->assertUnprocessable();
    $auditCount = DB::table('audit_events')->count();
    $answerUrl = $base.'/assignments/'.$assignment;
    $this->from($answerUrl)->post($answerUrl, ['answers' => 'Sensitive malformed collection'])->assertRedirect($answerUrl)
        ->assertSessionHasErrors('answers')->assertSessionMissing('_old_input.answers');
    $this->from($answerUrl)->post($answerUrl, ['answers' => [['question_key' => 'narrative', 'value' => 'Sensitive malformed rich answer']]])->assertRedirect($answerUrl)
        ->assertSessionHasErrors('answers.narrative')->assertSessionMissing('_old_input.answers');
    expect(DB::table('review_questionnaire_submissions')->count())->toBe(0)
        ->and(DB::table('audit_events')->count())->toBe($auditCount);
    $this->actingAs($owner->user)->get($base.'/assignments/'.$assignment)->assertNotFound();
    $this->postJson($base.'/manage/launch', ['cycle_id' => 0])->assertUnprocessable();
    $this->post($base.'/manage/cycles', ['name' => 'HTTP cycle', 'starts' => '2026-12-01', 'ends' => '2026-12-31'])->assertRedirect();
    $input = ['version_id' => $version->id, 'date' => '2026-12-22', 'scope' => 'team', 'subject_id' => $team->id, 'mode' => 'collective'];
    $this->get($base.'/manage?'.http_build_query($input))->assertOk()
        ->assertInertia(fn ($page) => $page->where('preview.targets.'.$key.'.name', $team->name)->missing('preview.accounts'));
    $confirm = $input + ['fingerprint' => $preview['fingerprint'], 'selections' => [$key => ['self_id' => $colleague->id]]];
    $this->post($base.'/manage/confirm', $confirm)->assertRedirect($base.'/manage?proposal='.$proposal);
    $this->post($base.'/manage/launch', ['cycle_id' => $cycle->id, 'proposal' => $proposal, 'version_id' => $version->id])->assertRedirect($base.'/manage?cycle='.$cycle->id);

    $workbench = app(QuestionnaireWorkbench::class);
    expect($workbench->detail($org, $other, $assignment)['assignment_id'])->toBe($assignment)
        ->and($workbench->assignments($org, $other)['items'])->toHaveCount(2)
        ->and($workbench->summary($org, $owner, $cycle->id)['items'][0]['launch_id'])->toBe($launch);
    expect(fn () => $workbench->detail($org, $owner, $assignment))->toThrow(NotFoundHttpException::class);
    $page = $workbench->assignments($org, $other, null, 1);
    expect($page['next'])->toBeString()->and(ctype_digit((string) $page['next']))->toBeFalse();
    expect($workbench->assignments($org, $other, $page['next'], 1)['items'])->toHaveCount(1);
    expect(fn () => $workbench->assignments($org, $owner, $page['next'], 1))->toThrow(NotFoundHttpException::class);

    expect(fn () => $workbench->summary($org, $other, $cycle->id))->toThrow(AuthorizationException::class);
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Elsewhere', 'elsewhere-questionnaire', 'XOF');
    $outsider = Membership::query()->where('organization_id', $foreign->id)->firstOrFail();
    expect(fn () => $workbench->detail($foreign, $outsider, $assignment))->toThrow(NotFoundHttpException::class);
    $answers = [['question_key' => 'narrative', 'value' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Evidence']]]]]]];
    $scopes = app(ReviewScopeDirectory::class);
    $before = $scopes->onDate($org->id, '2026-12-22');
    $after = new ReviewScopeSnapshot($before->units, [], $before->activeMembershipIds);
    $mock = Mockery::mock(ReviewScopeDirectory::class);
    $mock->shouldReceive('onDate')->with($org->id, '2026-12-22')->twice()->andReturn($before, $after);
    app()->instance(ReviewScopeDirectory::class, $mock);
    expect(fn () => app(SubmitReviewQuestionnaire::class)->handle($org, $other, $assignment, $answers))->toThrow(NotFoundHttpException::class)
        ->and(DB::table('review_questionnaire_submissions')->count())->toBe(0);
    app()->instance(ReviewScopeDirectory::class, $scopes);
    app(SubmitReviewQuestionnaire::class)->handle($org, $other, $assignment, $answers);
    $auditAfter = DB::table('audit_events')->count();
    $this->actingAs($other->user)->from($answerUrl)->post($answerUrl, ['answers' => $answers])
        ->assertRedirect($answerUrl)->assertSessionHasErrors('answers')->assertSessionMissing('_old_input.answers');
    $otherCycle->update(['status' => 'closed']);
    $futureAnswer = $base.'/assignments/'.DB::table('review_questionnaire_assignments')->orderByDesc('id')->value('id');
    $this->from($futureAnswer)->post($futureAnswer, ['answers' => $answers])
        ->assertRedirect($futureAnswer)->assertSessionHasErrors('answers')->assertSessionMissing('_old_input.answers');
    expect(DB::table('review_questionnaire_submissions')->count())->toBe(1)
        ->and(DB::table('audit_events')->count())->toBe($auditAfter);
    expect($workbench->detail($org, $other, $assignment)['submitted'])->toBeTrue()
        ->and($workbench->detail($org, $other, $assignment))->not->toHaveKey('answers')
        ->and($workbench->summary($org, $owner, $cycle->id)['items'][0])->toMatchArray(['submitted' => 1, 'assigned' => 1, 'targets' => 1])
        ->and($workbench->summary($org, $owner, $cycle->id)['items'][0])->not->toHaveKey('answers');
    TeamMember::query()->where('team_id', $team->id)->where('member_id', $other->id)->update(['ends' => '2026-12-21']);
    expect(fn () => $workbench->detail($org, $other, $assignment))->toThrow(NotFoundHttpException::class)
        ->and($workbench->assignments($org, $other)['items'])->toBe([])
        ->and(DB::table('review_questionnaire_assignments')->count())->toBe(2);
    $cycle->update(['status' => 'closed']);
    $this->actingAs($other->user)->get($base.'/assignments/'.$assignment)->assertNotFound();
    $this->postJson($base.'/assignments/'.$assignment, ['answers' => $answers])->assertNotFound();

    expect(fn () => app(SubmitReviewQuestionnaire::class)->handle($org, $other, $assignment, $answers))->toThrow(NotFoundHttpException::class);
    $revokedPage = $workbench->assignments($org, $other, null, 1);
    expect($revokedPage['items'])->toBe([])->and($revokedPage['next'])->toBeString()->and(ctype_digit((string) $revokedPage['next']))->toBeFalse();
    $this->travelBack();
});

it('only inherits current descendant units when the frozen scope explicitly permits them', function (): void {
    $member = new Membership;
    $member->id = 4;
    $policy = app(QuestionnaireReviewerAccess::class);
    $person = new ReviewStaffMember(9, 'Synthetic reviewer', 3, 4, null);
    $snapshot = new ReviewScopeSnapshot([
        1 => new ReviewUnitScope(1, 'Root', null, null),
        2 => new ReviewUnitScope(2, 'Child', 1, null),
        3 => new ReviewUnitScope(3, 'Grandchild', 2, null),
    ], [], [4]);
    $target = (object) ['role' => 'self', 'subject_kind' => 'unit', 'unit_id' => 1, 'include_descendants' => true];
    expect($policy->canRepresent($member, $person, $target, $snapshot))->toBeTrue();
    $target->include_descendants = false;
    expect($policy->canRepresent($member, $person, $target, $snapshot))->toBeFalse();
    $target->unit_id = 3;
    expect($policy->canRepresent($member, $person, $target, $snapshot))->toBeTrue();
});
