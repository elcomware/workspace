<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Location;
use Modules\Access\Models\Role;
use Modules\People\Models\Employee;
use Modules\People\Models\OnboardingPlan;
use Modules\People\Models\OnboardingTask;

it('limits onboarding notes to the plan participants and assigned milestones', function () {
    $owner = User::factory()->create();
    $employee = User::factory()->create();
    $manager = User::factory()->create();
    $coordinator = User::factory()->create();
    $assignee = User::factory()->create();
    $unrelated = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Onboarding QA', 'onboarding-qa');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $add = function (User $user, string $code) use ($org, $actor): Membership {
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', $code)->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id]);

        return $member;
    };
    $employeeSeat = $add($employee, 'member');
    $managerSeat = $add($manager, 'member');
    $coordinatorSeat = $add($coordinator, 'member');
    $assigneeSeat = $add($assignee, 'volunteer');
    $add($unrelated, 'volunteer');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'QA', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $profile = function (Membership $seat, string $ref, ?int $managerId = null) use ($org, $location): Employee {
        return Employee::create(['organization_id' => $org->id, 'member_id' => $seat->id, 'staff_no' => $ref, 'legal_name' => 'Test '.$ref, 'location_id' => $location->id, 'hired_on' => '2026-01-01', 'manager_id' => $managerId]);
    };
    $leader = $profile($managerSeat, 'QA-001');
    $newStarter = $profile($employeeSeat, 'QA-002', $leader->id);
    $plan = OnboardingPlan::create(['organization_id' => $org->id, 'employee_id' => $newStarter->id, 'owner_id' => $coordinatorSeat->id, 'starts' => '2026-02-01', 'status' => 'active']);
    $rootPlan = OnboardingPlan::create(['organization_id' => $org->id, 'employee_id' => $leader->id, 'owner_id' => $actor->id, 'starts' => '2026-01-01', 'status' => 'active']);
    $milestone = function (OnboardingPlan $p, Membership $seat, string $note, string $due) use ($org): OnboardingTask {
        return OnboardingTask::create(['organization_id' => $org->id, 'plan_id' => $p->id, 'owner_id' => $seat->id, 'title' => 'QA task', 'due_on' => $due, 'status' => 'To do', 'note' => $note]);
    };
    $milestone($plan, $coordinatorSeat, 'Private owner note', '2026-02-01');
    $assignedTask = $milestone($plan, $assigneeSeat, 'Assigned note', '2026-02-02');
    $milestone($rootPlan, $actor, 'Unrelated root note', '2026-01-01');

    $url = "/work/{$org->slug}/people?view=onboarding";
    $this->actingAs($unrelated)->get($url.'&open='.$newStarter->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('onboarding', 0)->has('tasks', 0));
    $this->actingAs($assignee)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('onboarding', 1)->where('onboarding.0.id', $plan->id)
        ->has('onboarding.0.tasks', 1)->where('onboarding.0.tasks.0.id', $assignedTask->id)
        ->where('onboarding.0.tasks.0.note', 'Assigned note')->has('tasks', 0));
    foreach ([$employee, $coordinator] as $participant) {
        $this->actingAs($participant)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('onboarding', 1)->where('onboarding.0.id', $plan->id)->has('onboarding.0.tasks', 2));
    }
    foreach ([$manager, $owner] as $full) {
        $this->actingAs($full)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('onboarding', 2)->where('onboarding.0.id', $plan->id)->has('onboarding.0.tasks', 2)->has('onboarding.1.tasks', 1));
    }
});
