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
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\ContributionDefinitions;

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
    $withoutAccount = $service->propose($org, $founder, $base + ['scope' => 'employee', 'subject_id' => $noAccount->id, 'parent_id' => $department->id]);
    expect(fn () => $service->submit($org, $lead, $department->id, 1))->toThrow(ValidationException::class);
    $service->submit($org, $founder, $company->id, 1);
    expect($service->decide($org, $approver, $company->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
    $service->submit($org, $lead, $department->id, 1);
    expect(fn () => $service->decide($org, $lead, $department->id, 1, 'validated', 'Self'))->toThrow(AuthorizationException::class);
    expect($service->decide($org, $director, $department->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
    $service->submit($org, $lead, $cleaning->id, 1);
    expect($service->decide($org, $director, $cleaning->id, 1, 'validated', 'Agreed')->status)->toBe('validated');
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
    $this->travelBack();
});
