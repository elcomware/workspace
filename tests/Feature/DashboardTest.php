<?php

namespace Tests\Feature;

use App\Models\PersonalNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
                ->has('overview.desk')
                ->where('view', 'overview')
                ->has('notes', 0)
                ->has('week', 0));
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
                ->has('overview.members')
                ->where('view', 'mine')
                ->missing('overview.priorities')
                ->missing('overview.scorecard')
                ->missing('overview.pipeline')
                ->missing('overview.desk')
                ->has('notes', 0));
    }

    public function test_notebook_does_not_load_organisation_dashboard_data()
    {
        $user = User::factory()->create();
        app(BootstrapOrganization::class)->handle($user, 'Notebook Demo', 'notebook-demo');
        $content = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'My private note']]]]];
        $note = PersonalNote::create(['user_id' => $user->id, 'content' => $content]);
        PersonalNote::create(['user_id' => User::factory()->create()->id, 'content' => $content]);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('notes', 0));
        $this->actingAs($user)->get('/dashboard?view=mine')->assertInertia(fn (Assert $page) => $page->has('notes', 0));

        $this->actingAs($user)
            ->get('/dashboard?view=notebook')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('view', 'notebook')
                ->where('overview', null)
                ->has('week', 7)
                ->has('notes', 1)
                ->where('notes.0.id', $note->id)
                ->where('notes.0.content', $content));
    }

    public function test_no_organisation_still_gets_notebook_fallback()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('overview', null)
                ->has('week', 7)
                ->has('notes'));
    }

    public function test_dashboard_reads_the_delivery_portfolio_once_for_overview_and_priorities()
    {
        $user = User::factory()->create();
        app(BootstrapOrganization::class)->handle($user, 'Portfolio QA', 'portfolio-qa');

        DB::enableQueryLog();
        try {
            $this->actingAs($user)->get('/dashboard')->assertOk();
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame(1, $queries->filter(fn (string $sql) => str_contains($sql, 'from "board_columns"'))->count());
    }
}
