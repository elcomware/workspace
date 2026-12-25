<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\ContributionDefinition;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicContribution;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\ContributionCheckins;
use Modules\Strategy\Services\ContributionDefinitions;
use Modules\Strategy\Services\ContributionWorkspace;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('cascades company, unit, team and cleaner goals without changing the authoritative indicator', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Contributions', 'contributions', 'XOF');
    $founder = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $member = fn () => Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $lead = $member();
    $cleanerAccount = $member();
    $unrelated = $member();
    $director = $member();
    $approver = $member();
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $founder, ['member_id' => $approver->id, 'role_id' => $role->id]);
    $root = Unit::create(['organization_id' => $org->id, 'name' => 'Direction', 'code' => 'DIR', 'lead_id' => $director->id]);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS', 'parent_id' => $root->id, 'lead_id' => $lead->id]);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Cleaning', 'lead_id' => $lead->id]);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $position = Position::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'title' => 'Operations', 'grade' => 'A', 'description' => '']);
    $staff = function ($m, $name, $manager = null) use ($org, $location, $position) {
        $employee = Employee::create(['organization_id' => $org->id, 'member_id' => $m?->id, 'staff_no' => $name, 'legal_name' => $name, 'location_id' => $location->id, 'hired_on' => '2026-01-01', 'manager_id' => $manager?->id]);
        EmploymentContract::create(['organization_id' => $org->id, 'employee_id' => $employee->id, 'position_id' => $position->id, 'category' => 'permanent', 'starts' => '2026-01-01', 'base_pay' => 10000, 'frequency' => 'monthly', 'currency' => 'XOF']);

        return $employee;
    };
    $manager = $staff($lead, 'Head');
    $cleaner = $staff($cleanerAccount, 'Cleaner', $manager);
    $noAccount = $staff(null, 'No account');
    foreach ([$lead, $cleanerAccount] as $m) {
        TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $m->id, 'starts' => '2026-01-01']);
    }
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 plan', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $founder->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $root->id, 'owner_id' => $founder->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Safe workplace', 'owner_id' => $founder->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
    $indicator = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => 'Compliance', 'unit' => '%', 'baseline' => '30', 'target' => '65', 'direction' => 'increase', 'cadence' => 'monthly']);
    $service = app(ContributionDefinitions::class);
    $definition = ['title' => 'Complete daily checks', 'baseline' => '0', 'target' => '10', 'unit' => 'checks', 'direction' => 'increase', 'starts' => '2026-12-01', 'ends' => '2026-12-31', 'method' => 'Checklist'];
    $base = ['objective_id' => $objective->id, 'indicator_id' => $indicator->id, 'relationship' => 'supporting', 'definition' => $definition];
    $company = $service->propose($org, $founder, $base + ['scope' => 'organization']);
    $short = $service->propose($org, $founder, array_replace($base, ['definition' => array_replace($definition, ['starts' => '2026-12-15', 'ends' => '2026-12-25'])]) + ['scope' => 'organization']);
    expect(fn () => $service->propose($org, $founder, $base + ['scope' => 'unit', 'subject_id' => $unit->id, 'parent_id' => $short->id]))->toThrow(ValidationException::class);
    $department = $service->propose($org, $founder, $base + ['scope' => 'unit', 'subject_id' => $unit->id, 'parent_id' => $company->id]);
    $cleaning = $service->propose($org, $founder, $base + ['scope' => 'team', 'subject_id' => $team->id, 'parent_id' => $department->id]);
    $personal = $service->propose($org, $cleanerAccount, $base + ['scope' => 'employee', 'subject_id' => $cleaner->id, 'parent_id' => $cleaning->id]);
    expect($personal->parent_id)->toBe($cleaning->id)->and($personal->employee_id)->toBe($cleaner->id);
    expect(fn () => $service->propose($org, $founder, $base + ['scope' => 'employee', 'subject_id' => $noAccount->id, 'parent_id' => $cleaning->id]))->toThrow(ValidationException::class);
    $withoutAccount = $service->propose($org, $founder, $base + ['scope' => 'employee', 'subject_id' => $noAccount->id, 'parent_id' => $department->id]);
    expect(fn () => $service->submit($org, $lead, $department->id, 1))->toThrow(ValidationException::class);
    $service->submit($org, $founder, $company->id, 1);
    expect($service->decide($org, $approver, $company->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
    $service->submit($org, $lead, $department->id, 1);
    expect(fn () => $service->decide($org, $lead, $department->id, 1, 'validated', 'Self'))->toThrow(AuthorizationException::class);
    expect($service->decide($org, $director, $department->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
    $service->submit($org, $lead, $cleaning->id, 1);
    $cleaningVersion = $service->decide($org, $director, $cleaning->id, 1, 'validated', 'Agreed');
    expect($cleaningVersion->status)->toBe('validated');
    $service->submit($org, $founder, $withoutAccount->id, 1);
    expect($service->decide($org, $lead, $withoutAccount->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
    expect(fn () => $service->propose($org, $unrelated, $base + ['scope' => 'employee', 'subject_id' => $cleaner->id]))->toThrow(AuthorizationException::class);
    expect(fn () => $service->propose($org, $founder, array_replace($base, ['relationship' => 'candidate_result']) + ['scope' => 'unit', 'subject_id' => $unit->id]))->toThrow(ValidationException::class);
    $submitted = $service->submit($org, $cleanerAccount, $personal->id, 1);
    expect($submitted->status)->toBe('submitted');
    expect(fn () => $service->decide($org, $cleanerAccount, $personal->id, 1, 'validated', 'Self approval'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->decide($org, $unrelated, $personal->id, 1, 'validated', 'Not assigned'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->decide($org, $lead, $personal->id, 1, 'returned', ''))->toThrow(ValidationException::class);
    $indicator->update(['target' => '70']);
    expect(fn () => $service->decide($org, $lead, $personal->id, 1, 'validated', 'Changed source'))->toThrow(ValidationException::class);
    $indicator->update(['target' => '65']);
    $returned = $service->decide($org, $lead, $personal->id, 1, 'returned', '0');
    expect($returned->status)->toBe('returned')->and($returned->getAttribute('decision_reason'))->toBe('0');
    expect(fn () => $returned->update(['target' => '99']))->toThrow(LogicException::class);
    $revision = $service->revise($org, $cleanerAccount, $personal->id, 1, array_replace($definition, ['method' => 'Signed daily checklist']));
    expect($revision->revision)->toBe(2)->and($revision->previous_id)->toBe($returned->id);
    expect(fn () => $service->submit($org, $cleanerAccount, $personal->id, 1))->toThrow(ValidationException::class);
    $service->submit($org, $cleanerAccount, $personal->id, 2);
    $lead->update(['status' => 'inactive']);
    expect(fn () => $service->decide($org, $lead, $personal->id, 2, 'validated', 'Inactive lead'))->toThrow(AuthorizationException::class);
    $lead->update(['status' => 'active']);
    TeamMember::query()->where('organization_id', $org->id)->where('team_id', $team->id)->where('member_id', $cleanerAccount->id)->update(['ends' => '2026-12-21']);
    expect(fn () => $service->decide($org, $lead, $personal->id, 2, 'validated', 'Moved out of team'))->toThrow(ValidationException::class);
    TeamMember::query()->where('organization_id', $org->id)->where('team_id', $team->id)->where('member_id', $cleanerAccount->id)->update(['ends' => null]);
    $approved = $service->decide($org, $lead, $personal->id, 2, 'validated', 'Agreed.');
    expect($approved->status)->toBe('validated')->and($approved->target)->toBe('10.000000')
        ->and($returned->fresh()->status)->toBe('returned')->and($indicator->fresh()->target)->toBe('65.000000')
        ->and(DB::table('measurements')->where('organization_id', $org->id)->count())->toBe(0);
    expect(fn () => $personal->update(['parent_id' => $department->id]))->toThrow(LogicException::class);
    expect(fn () => $service->propose($org, $founder, $base + ['scope' => 'organization', 'status' => 'validated']))->toThrow(ValidationException::class);
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign', 'foreign-contribution', 'XOF');
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->firstOrFail();
    expect(fn () => $service->submit($org, $foreignActor, $personal->id, 2))->toThrow(AuthorizationException::class);
    if (DB::getDriverName() === 'pgsql') {
        $precise = $service->propose($org, $founder, array_replace($base, ['definition' => array_replace($definition, ['target' => '12345678901234.123456'])]) + ['scope' => 'organization']);
        expect($precise->definitions()->firstOrFail()->target)->toBe('12345678901234.123456');
    }
    $checkins = app(ContributionCheckins::class);
    $entry = ['period_start' => '2026-12-01', 'period_end' => '2026-12-20', 'observed_on' => '2026-12-20', 'kind' => 'scalar', 'value' => '8.25', 'note' => 'Signed inspection records.'];
    $paper = $checkins->submit($org, $lead, $cleaning->id, $cleaningVersion->id, 0, array_replace($entry, ['note' => 'Team paper checklist recorded by lead.']));
    expect($paper->submitted_by)->toBe($lead->id)->and($checkins->decide($org, $director, $paper->id, 'validated', 'Independent paper record verification')->status)->toBe('validated');
    $scalar = $checkins->submit($org, $cleanerAccount, $personal->id, $approved->id, 0, $entry);
    expect($scalar->value)->toBe('8.250000')->and($checkins->decide($org, $lead, $scalar->id, 'validated', 'Checked')->status)->toBe('validated');
    $new = $service->revise($org, $cleanerAccount, $personal->id, 2, array_replace($definition, ['target' => '12', 'starts' => '2026-12-21']));
    $service->submit($org, $cleanerAccount, $personal->id, 3);
    $service->decide($org, $lead, $personal->id, 3, 'validated', 'New period');
    expect(fn () => $checkins->submit($org, $cleanerAccount, $personal->id, $new->id, 1, $entry))->toThrow(ValidationException::class);
    $fixed = $checkins->submit($org, $cleanerAccount, $personal->id, $approved->id, 1, array_replace($entry, ['value' => '9']));
    expect($fixed->definition_id)->toBe($approved->id)->and($fixed->previous_id)->toBe($scalar->id);
    $checkins->decide($org, $lead, $fixed->id, 'validated', 'Corrected');
    $ratio = $service->propose($org, $cleanerAccount, array_replace($base, ['relationship' => 'candidate_result', 'definition' => array_replace($definition, ['unit' => '%', 'target' => '65', 'measurement_kind' => 'ratio'])]) + ['scope' => 'employee', 'subject_id' => $cleaner->id]);
    $service->submit($org, $cleanerAccount, $ratio->id, 1);
    $ratioVersion = $service->decide($org, $lead, $ratio->id, 1, 'validated', 'Ratio metric');
    $ratioEntry = ['period_start' => '2026-12-01', 'period_end' => '2026-12-20', 'observed_on' => '2026-12-20', 'kind' => 'ratio', 'numerator' => '9', 'denominator' => '10', 'note' => 'Nine compliant out of ten inspected.'];
    expect(fn () => $checkins->submit($org, $cleanerAccount, $personal->id, $approved->id, 2, $ratioEntry))->toThrow(ValidationException::class);
    $checkin = $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 0, $ratioEntry);
    expect($checkin->status)->toBe('submitted')->and($checkin->numerator)->toBe('9.000000');
    expect(fn () => $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 0, $ratioEntry))->toThrow(ValidationException::class);
    expect(fn () => $checkins->decide($org, $cleanerAccount, $checkin->id, 'validated', 'Self'))->toThrow(AuthorizationException::class);
    expect(fn () => $checkins->decide($org, $unrelated, $checkin->id, 'validated', 'Not assigned'))->toThrow(AuthorizationException::class);
    expect(fn () => $checkins->decide($org, $foreignActor, $checkin->id, 'validated', 'Foreign'))->toThrow(AuthorizationException::class);
    $validated = $checkins->decide($org, $lead, $checkin->id, 'validated', 'Checked source.');
    expect($validated->status)->toBe('validated');
    expect(fn () => $validated->update(['numerator' => '1']))->toThrow(LogicException::class);
    expect(fn () => $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 1, array_replace($ratioEntry, ['numerator' => '11'])))->toThrow(ValidationException::class);
    $correction = $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 1, array_replace($ratioEntry, ['numerator' => '8']));
    expect($correction->revision)->toBe(2)->and($correction->previous_id)->toBe($validated->id)->and($validated->fresh()->status)->toBe('validated');
    expect(fn () => $checkins->decide($org, $lead, $checkin->id, 'returned', 'Stale'))->toThrow(ValidationException::class);
    $checkins->decide($org, $lead, $correction->id, 'returned', 'Reconcile checklist');
    expect(fn () => $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 0, array_replace($ratioEntry, ['period_start' => '2026-12-19', 'period_end' => '2026-12-21', 'observed_on' => '2026-12-21'])))->toThrow(ValidationException::class);
    expect(DB::table('measurements')->where('organization_id', $org->id)->count())->toBe(0);
    $pending = $checkins->submit($org, $cleanerAccount, $ratio->id, $ratioVersion->id, 2, array_replace($ratioEntry, ['note' => 'Confidential evidence visible only to authorised participants.']));
    $privateDraft = $service->revise($org, $cleanerAccount, $personal->id, 3, array_replace($definition, ['title' => 'Private unsubmitted proposal', 'method' => 'Private draft narrative']));
    $workspace = app(ContributionWorkspace::class);
    $mine = $workspace->read($org, $cleanerAccount, 'mine', 1, $personal->id);
    expect($mine['total'])->toBe(2)->and($mine['detail']['id'])->toBe($personal->id)->and($mine['detail']['definition_id'])->toBe($privateDraft->id)->and($mine['detail']['can_submit'])->toBeTrue();
    $managerView = $workspace->read($org, $lead, 'all', 1, $personal->id);
    expect($managerView['detail']['definition_id'])->toBe($new->id)->and($managerView['detail']['can_submit'])->toBeFalse();
    expect(json_encode($managerView, JSON_THROW_ON_ERROR))->not->toContain('Private draft narrative', 'Private unsubmitted proposal');
    expect(json_encode($workspace->read($org, $founder, 'all', 1, $personal->id), JSON_THROW_ON_ERROR))->not->toContain('Private draft narrative');
    expect(array_column($mine['items'], 'id'))->toContain($personal->id, $ratio->id)->not->toContain($cleaning->id, $withoutAccount->id);
    expect($workspace->read($org, $unrelated, 'all')['total'])->toBe(0);
    expect(fn () => $workspace->read($org, $cleanerAccount, 'all', 1, $withoutAccount->id))->toThrow(NotFoundHttpException::class);
    expect(fn () => $workspace->read($org, $foreignActor, 'all'))->toThrow(AuthorizationException::class);
    expect($workspace->read($org, $lead, 'all')['total'])->toBeGreaterThanOrEqual(4);
    expect(array_column($workspace->read($org, $lead, 'queue')['items'], 'id'))->toContain($ratio->id);
    expect($workspace->read($org, $cleanerAccount, 'queue')['total'])->toBe(0);
    expect($workspace->read($org, $lead, 'all', 1, $ratio->id)['detail']['checkins'][0]['id'])->toBe($pending->id)
        ->and($workspace->read($org, $lead, 'all', 1, $ratio->id)['detail']['checkins'][0]['can_decide'])->toBeTrue()
        ->and($workspace->read($org, $cleanerAccount, 'all', 1, $ratio->id)['detail']['checkins'][0]['can_decide'])->toBeFalse();
    expect(json_encode($workspace->read($org, $unrelated, 'all')))->not->toContain('Confidential evidence');
    expect($workspace->read($org, $founder, 'all')['total'])->toBeGreaterThanOrEqual(7);
    $measure = function () use ($workspace, $org, $founder) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $data = $workspace->read($org, $founder, 'all');

            return [count(DB::getQueryLog()), count($data['items']), strlen(json_encode($data, JSON_THROW_ON_ERROR))];
        } finally {
            DB::disableQueryLog();
        }
    };
    $make = function (int $count) use ($org, $founder, $objective, $definition) {
        for ($i = 0; $i < $count; $i++) {
            $c = StrategicContribution::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'scope' => 'organization', 'relationship' => 'supporting', 'assigned_by' => $founder->id]);
            ContributionDefinition::create($definition + ['organization_id' => $org->id, 'contribution_id' => $c->id, 'revision' => 1, 'pillar' => 'process', 'status' => 'draft', 'created_by' => $founder->id]);
        }
    };
    $make(25);
    $small = $measure();
    $make(475);
    $large = $measure();
    expect($small[1])->toBe(25)->and($large[1])->toBe(25)->and($small[0])->toBe($large[0])->and($large[2])->toBeLessThan($small[2] + 1000);
    $url = '/work/'.$org->slug.'/strategy/contributions';
    $this->actingAs($cleanerAccount->user)->get($url.'?view=mine&source=my-work&open='.$personal->id)->assertOk()->assertInertia(fn ($page) => $page->component('strategy/contributions')->where('source', 'my-work')->where('self_subjects', [['id' => $cleaner->id, 'label' => 'Cleaner']])->where('can_review', false)->where('detail.id', $personal->id)->where('detail.objective_title', 'Safe workplace')->where('detail.indicator_name', 'Compliance')->where('total', 2));
    $this->actingAs($lead->user)->get($url.'?source=my-work&view=all')->assertOk()->assertInertia(fn ($page) => $page->where('view', 'mine')->where('total', 0)->where('self_subjects', [['id' => $manager->id, 'label' => 'Head']])->where('can_review', true));
    $this->get($url.'?source=my-work&open='.$personal->id)->assertNotFound();
    $this->get($url.'?view=all&open='.$personal->id)->assertOk()->assertInertia(fn ($page) => $page->where('detail.id', $personal->id)->where('detail.title', 'Complete daily checks'));
    $this->actingAs($unrelated->user)->get($url.'?view=all&open='.$personal->id)->assertNotFound();
    $this->actingAs($cleanerAccount->user)->postJson('/work/'.$org->slug.'/strategy/contribution-checkins/'.$pending->id.'/decide', ['decision' => 'validated', 'reason' => 'Not permitted'])->assertForbidden();
    $this->actingAs($foreignActor->user)->get($url)->assertNotFound();
    // Personal unsubmitted text is also protected from direct admin publish/revise.
    $this->actingAs($founder->user)->postJson($url.'/'.$personal->id.'/submit', ['revision' => $privateDraft->revision])->assertForbidden();
    $this->postJson($url.'/'.$personal->id.'/submit', ['revision' => 1])->assertForbidden();
    $this->postJson($url.'/'.$personal->id.'/revise', ['revision' => $privateDraft->revision, 'definition' => $definition])->assertForbidden();
    expect($privateDraft->fresh()->status)->toBe('draft');
    $this->actingAs($cleanerAccount->user)->getJson($url.'/choices?kind=scopes')->assertOk()->assertJsonPath('scopes.0', 'employee');
    $this->getJson($url.'/choices?kind=subjects&scope=employee')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $cleaner->id);
    $this->getJson($url.'/choices?kind=objectives&scope=employee&subject='.$unrelated->id)->assertForbidden();
    $this->getJson($url.'/choices?kind=objectives&scope=employee&subject='.$cleaner->id)->assertOk()->assertJsonFragment(['id' => $objective->id, 'label' => $objective->title]);
    $this->getJson($url.'/choices?kind=indicators&scope=employee&subject='.$cleaner->id.'&objective='.$objective->id)->assertOk()->assertJsonFragment(['id' => $indicator->id]);
    $this->getJson($url.'/choices?kind=parents&scope=employee&subject='.$cleaner->id.'&objective='.$objective->id)->assertOk()->assertJsonFragment(['id' => $cleaning->id]);
    $this->actingAs($founder->user)->getJson($url.'/choices?kind=subjects&scope=employee&search=No%20account')->assertOk()->assertJsonPath('items.0.no_account', true);
    $this->actingAs($cleanerAccount->user)->postJson($url.'?source=invalid', $base + ['scope' => 'employee', 'subject_id' => $cleaner->id])->assertUnprocessable();
    $created = $this->post($url.'?source=my-work&view=mine&page=2&search=checks', $base + ['scope' => 'employee', 'subject_id' => $cleaner->id, 'parent_id' => $cleaning->id])->assertRedirect();
    parse_str((string) parse_url((string) $created->headers->get('Location'), PHP_URL_QUERY), $context);
    expect($context)->toMatchArray(['source' => 'my-work', 'view' => 'mine', 'page' => '2', 'search' => 'checks']);
    expect($context['open'])->not->toBeEmpty();
    $createdId = (int) $context['open'];
    $this->post($url.'/'.$createdId.'/submit?source=my-work&view=mine&search=checks', ['revision' => 1])->assertRedirect();
    expect(ContributionDefinition::query()->where('organization_id', $org->id)->where('contribution_id', $createdId)->firstOrFail()->status)->toBe('submitted');
    $this->postJson($url.'/'.$createdId.'/decide', ['revision' => 1, 'decision' => 'validated', 'reason' => 'Self'])->assertForbidden();
    $this->actingAs($lead->user)->post($url.'/'.$createdId.'/decide?view=queue&page=1&search=checks', ['revision' => 1, 'decision' => 'validated', 'reason' => 'Checked'])->assertRedirect();
    expect(ContributionDefinition::query()->where('organization_id', $org->id)->where('contribution_id', $createdId)->firstOrFail()->status)->toBe('validated');

    // A lead with authority over a shared employee only through their team cannot browse the other team's parent.
    $otherTeam = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Evening team', 'lead_id' => $unrelated->id]);
    TeamMember::create(['organization_id' => $org->id, 'team_id' => $otherTeam->id, 'member_id' => $cleanerAccount->id, 'starts' => '2026-01-01']);
    $otherParent = $service->propose($org, $founder, $base + ['scope' => 'team', 'subject_id' => $otherTeam->id, 'parent_id' => $department->id]);
    $service->submit($org, $unrelated, $otherParent->id, 1);
    $service->decide($org, $director, $otherParent->id, 1, 'validated', 'Approved');
    $this->actingAs($unrelated->user)->getJson($url.'/choices?kind=parents&scope=employee&subject='.$cleaner->id.'&objective='.$objective->id)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $otherParent->id);
    $this->travelBack();
});
