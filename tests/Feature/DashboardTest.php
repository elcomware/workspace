<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_renders_contract_overview_props_for_member()
    {
        $user = User::factory()->create();
        app(BootstrapOrganization::class)->handle($user, 'Studio Demo', 'studio-demo');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('overview.organization.slug', 'studio-demo')
                ->has('overview.portfolio.projects')
                ->has('overview.portfolio.tasks')
                ->has('overview.pipeline.openLeads')
                ->has('overview.pipeline.proposalsAwaitingDecision')
                ->has('overview.scorecard.areas')
                ->has('overview.priorities')
                ->has('overview.desk'));
    }

    public function test_my_work_view_loads_for_member()
    {
        $user = User::factory()->create();
        app(BootstrapOrganization::class)->handle($user, 'Work Demo', 'work-demo');

        $this->actingAs($user)
            ->get('/dashboard?view=mine')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('overview.organization.slug', 'work-demo')
                ->has('overview.portfolio.tasks')
                ->has('overview.priorities'));
    }
}
