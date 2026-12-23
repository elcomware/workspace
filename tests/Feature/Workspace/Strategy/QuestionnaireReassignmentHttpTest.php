<?php

use App\Models\Membership;
use App\Models\User;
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

it('enforces private management and rejects stale or completed replacement across HTTP', function (): void {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $this->withoutVite();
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
    $base = "/work/{$org->slug}/performance/questionnaires/manage/assignments";
    $url = $base.'/'.$assignment.'/reassign';
    $payload = ['version_id' => $version->id, 'revision' => 0, 'employee_id' => $lead->id, 'reason' => 'Representative changed'];
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($other->user)->get($url)->assertForbidden();
    $this->postJson($url, $payload)->assertForbidden();
    $this->actingAs($owner->user)->get($base.'?cycle='.$cycle->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('seats.items.0.assignment_id', $assignment)->missing('seats.items.0.answers'));
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn ($page) => $page->where('seat.version_id', $version->id)->missing('seat.accounts')->missing('seat.answers'));
    $this->from($url)->post($url, array_replace($payload, ['revision' => 77]))->assertRedirect($url)
        ->assertSessionHasErrors('assignment')->assertSessionMissing('_old_input.reason');
    $this->post($url, $payload)->assertRedirect($url);
    $this->postJson($url, $payload)->assertUnprocessable();
    $this->actingAs($other->user)->get("/work/{$org->slug}/performance/questionnaires/assignments/".$assignment)->assertNotFound();
    $this->actingAs($owner->user)->get("/work/{$org->slug}/performance/questionnaires/assignments/".$assignment)->assertOk();
    $answers = [['question_key' => 'narrative', 'value' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Evidence']]]]]]];
    app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, $answers);
    $event = (int) DB::table('review_questionnaire_reassignments')->value('id');
    $this->postJson($url, array_replace($payload, ['revision' => $event, 'employee_id' => $colleague->id]))->assertUnprocessable();
    expect(DB::table('review_questionnaire_reassignments')->count())->toBe(1);
    $this->travelBack();
});
