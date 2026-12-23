<?php

use App\Contracts\Strategy\PersonalGoalLinks;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\ContributionDefinitions;

it('links only currently owned validated contributions and rechecks revoked access', function () {
    $this->travelTo(now()->setDate(2027, 1, 1));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Personal Goals', 'personal-goals', 'XOF');
    $founder = Membership::query()->where('organization_id', $org->id)->sole();
    $lead = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $reviewer = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $founder, ['member_id' => $reviewer->id, 'role_id' => $role->id]);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS', 'lead_id' => $lead->id]);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2027 plan', 'starts' => '2027-01-01', 'ends' => '2027-12-31', 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $founder->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2027, 'unit_id' => $unit->id, 'owner_id' => $founder->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Safe workplace', 'owner_id' => $founder->id, 'weight' => '100', 'due_on' => '2027-12-31', 'level' => 'company']);
    $definitions = app(ContributionDefinitions::class);
    $contribution = $definitions->propose($org, $founder, [
        'objective_id' => $objective->id, 'relationship' => 'supporting', 'scope' => 'unit', 'subject_id' => $unit->id,
        'definition' => ['title' => 'Private safety goal', 'baseline' => '0', 'target' => '10', 'unit' => 'checks', 'direction' => 'increase', 'starts' => '2027-01-01', 'ends' => '2027-01-31', 'method' => 'Checklist'],
    ]);
    $links = app(PersonalGoalLinks::class);
    expect($links->byIds($org, $lead, [$contribution->id]))->toBe([]);
    $definitions->submit($org, $lead, $contribution->id, 1);
    $definitions->decide($org, $reviewer, $contribution->id, 1, 'validated', 'Confirmed');
    expect($links->byIds($org, $lead, [$contribution->id]))->toBe([$contribution->id => 'Private safety goal'])
        ->and($links->byIds($org, $founder, [$contribution->id]))->toBe([]);
    $unrelated = [];
    for ($i = 0; $i < 500; $i++) {
        $unrelated[] = ['organization_id' => $org->id, 'name' => 'Unit '.$i, 'code' => 'U'.$i];
    }
    foreach (array_chunk($unrelated, 50) as $chunk) {
        DB::table('units')->insert($chunk);
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect($links->byIds($org, $lead, [$contribution->id]))->toBe([$contribution->id => 'Private safety goal']);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(count($queries))->toBeLessThan(12)
        ->and(json_encode($queries, JSON_THROW_ON_ERROR))->not->toContain('team_members')->not->toContain('legal_name');
    $todos = app(PersonalTodos::class);
    $rule = new RecurrenceRule('2027-01-01', 'once');
    expect(fn () => $todos->create($org, $founder, 'Check', null, $rule, 'UTC', contribution: $contribution->id))->toThrow(ValidationException::class);
    $series = $todos->create($org, $lead, 'Check', null, $rule, 'UTC', contribution: $contribution->id);
    $row = $todos->list($org, $lead, '2027-01-01', '2027-01-02')['items'][0];
    expect($row['contribution'])->toBe(['id' => $contribution->id, 'label' => 'Private safety goal']);
    $unit->update(['lead_id' => $founder->id]);
    $row = $todos->list($org, $lead, '2027-01-01', '2027-01-02')['items'][0];
    expect($row['contribution'])->toBeNull()->and($row['contribution_unavailable'])->toBeTrue();
    $todos->setStatus($org, $lead, $row['id'], $row['version'], 'done');
    expect(DB::table('personal_todo_series')->where('id', $series)->value('contribution_id'))->toBe($contribution->id)
        ->and(DB::table('contribution_checkins')->where('contribution_id', $contribution->id)->count())->toBe(0);
});
