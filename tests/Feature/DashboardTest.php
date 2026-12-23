<?php

namespace Tests\Feature;

use App\Contracts\Access\MembershipRoles;
use App\Http\Controllers\DashboardController;
use App\Models\PersonalNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;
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
                ->component('dashboard/personal-desk')
                ->where('overview.organization.slug', 'work-demo')
                ->has('overview.portfolio.tasks')
                ->has('overview.members')
                ->where('view', 'mine')
                ->has('overview.personal.items')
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

    public function test_my_work_without_an_organization_keeps_the_private_notebook_fallback()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard?view=mine')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('view', 'mine')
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

    public function test_dashboard_reuses_display_role_and_inbox_count_only_for_the_same_request(): void
    {
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Alpha Display', 'alpha-display');
        $other = app(BootstrapOrganization::class)->handle($user, 'Zeta Display', 'zeta-display');
        $role = app(MembershipRoles::class)->primaryRoleTitle($user->id, $org->id);
        $messages = [];
        foreach ([$org, $other] as $tenant) {
            $conversation = Conversation::create([
                'organization_id' => $tenant->id,
                'title' => 'QA conversation',
                'contact_name' => 'Synthetic contact',
                'channel' => 'email',
                'contact' => 'fixture@example.test',
                'topic' => 'QA',
                'stage' => 'New',
                'summary' => 'QA',
                'last_message_at' => now(),
            ]);
            $messages[$tenant->id] = ConversationMessage::create([
                'organization_id' => $tenant->id,
                'conversation_id' => $conversation->id,
                'direction' => 'client',
                'body' => 'QA',
                'sent_at' => now(),
            ]);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('overview.organization.slug', 'alpha-display')
                ->where('workspace.role', $role)
                ->where('overview.me.role', $role)
                ->where('workspace.unread', 1)
                ->where('overview.desk.unread.count', 1));
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(1, $queries->filter(fn (string $sql) => str_contains($sql, 'from "conversation_messages"') && str_contains($sql, 'count('))->count());
        $this->assertSame(1, $queries->filter(fn (string $sql) => str_contains($sql, '"roles"."title"') && str_contains($sql, '"role_assignments"') && str_contains($sql, 'limit 1'))->count());

        $messages[$org->id]->forceFill(['read_at' => now()])->save();
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('workspace.unread', 0)
            ->where('overview.desk.unread.count', 0));
        $this->assertNull($messages[$other->id]->fresh()->read_at);

        // Force a mismatched server-side display snapshot within an otherwise
        // real authenticated request. The controller must fall back to reads
        // for its selected organisation, not accept the mismatched values.
        Route::get('/qa-dashboard-display', function (Request $request) use ($user, $other) {
            $request->attributes->set('workspace.display_summary', [
                'user_id' => $user->id,
                'organization_id' => $other->id,
                'role' => 'Other organisation display',
                'unread' => 99,
            ]);

            return app()->call([app(DashboardController::class), '__invoke']);
        })->middleware(['web', 'auth']);
        $this->actingAs($user)->get('/qa-dashboard-display')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('overview.organization.slug', 'alpha-display')
            ->where('overview.me.role', $role)
            ->where('overview.desk.unread.count', 0));
    }
}
