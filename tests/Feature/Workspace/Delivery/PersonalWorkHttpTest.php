<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('creates and updates private work over member scoped routes without revealing notes to others', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'My Work', 'my-work');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $other = User::factory()->create();
    Membership::query()->create(['organization_id' => $org->id, 'user_id' => $other->id, 'status' => 'active']);
    $foreign = User::factory()->create();
    app(OrganizationProvisioning::class)->bootstrap($foreign, 'Other', 'other');
    $base = '/work/my-work/delivery/personal-todos';
    $today = now($user->timezone)->toDateString();
    $data = ['title' => 'Prepare report', 'notes' => 'Private notes', 'due_on' => $today, 'frequency' => 'once', 'start' => '09:15', 'end' => '10:00'];
    $this->postJson($base, $data)->assertUnauthorized();
    $this->actingAs($foreign)->postJson($base, $data)->assertNotFound();
    $this->actingAs($user)->postJson($base, $data + ['owner_membership_id' => $owner->id])->assertUnprocessable();
    $this->post($base, $data)->assertStatus(406)->assertSessionMissing('_old_input.notes');
    $this->post($base, $data, ['Accept' => 'application/json'])->assertStatus(406)->assertSessionMissing('_old_input.notes');
    $this->postJson($base, $data)->assertCreated();
    $this->get('/dashboard?view=mine')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('overview.google_calendar_available', true)->where('overview.personal.items.0.version', 1)
        ->where('overview.personal.items.0.timezone', $user->timezone)
        ->where('overview.personal.items.0.startUtc', Carbon::parse($today.' 09:15', $user->timezone)->utc()->toIso8601String())
        ->where('overview.personal.items.0.endUtc', Carbon::parse($today.' 10:00', $user->timezone)->utc()->toIso8601String())
        ->where('overview.personal.items.0.title', 'Prepare report')->missing('overview.personal.items.0.notes'));
    $id = DB::table('personal_todo_occurrences')->where('owner_membership_id', $owner->id)->value('id');
    $this->getJson($base.'/'.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('notes', 'Private notes');
    $this->actingAs($other)->getJson($base.'/'.$id)->assertNotFound();
    $this->patchJson($base.'/'.$id.'/status', ['version' => 1, 'status' => 'done'])->assertNotFound();
    $this->get('/dashboard?view=mine')->assertInertia(fn (Assert $page) => $page->has('overview.personal.items', 0));
    $this->actingAs($user)->patchJson($base.'/'.$id.'/status', ['version' => 1, 'status' => 'done'])->assertOk();
    $this->patchJson($base.'/'.$id.'/status', ['version' => 1, 'status' => 'todo'])->assertUnprocessable();
    $this->get('/dashboard?view=mine&work_filter=done')->assertInertia(fn (Assert $page) => $page->where('overview.personal.items.0.status', 'done'));
});

it('runs server paging for personal work and excludes other members shared project tasks and descriptions', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Scope', 'scope-todos');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $other = User::factory()->create();
    $member = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $other->id, 'status' => 'active']);
    $this->actingAs($user)->post('/work/scope-todos/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    $this->post('/work/scope-todos/delivery/desk/projects', ['name' => 'Client project', 'account_id' => $account, 'manager_id' => $owner->id, 'stage' => 'Develop'])->assertRedirect();
    $project = DB::table('projects')->where('organization_id', $org->id)->value('id');
    $this->post('/work/scope-todos/delivery/desk/projects/'.$project.'/tasks', ['title' => 'Other private description', 'lane' => 'To do', 'priority' => 'Medium', 'points' => 1, 'assignee_id' => $member->id])->assertRedirect();
    $base = '/work/scope-todos/delivery/personal-todos';
    $this->getJson($base.'/choices?kind=project&search=Client')->assertOk()->assertJsonPath('items.0.label', 'Client project');
    $this->actingAs($other)->getJson($base.'/choices?kind=project&search=Client')->assertOk()->assertJsonPath('items.0.label', 'Client project');
    $outsider = User::factory()->create();
    Membership::query()->create(['organization_id' => $org->id, 'user_id' => $outsider->id, 'status' => 'active']);
    $this->actingAs($outsider)->getJson($base.'/choices?kind=project&search=Client')->assertOk()->assertJsonCount(0, 'items');
    $this->actingAs($user);
    $today = now($user->timezone)->toDateString();
    for ($i = 0; $i < 26; $i++) {
        $this->postJson($base, ['title' => 'Task '.$i, 'due_on' => $today, 'frequency' => 'once'])->assertCreated();
    }
    $this->get('/dashboard?view=mine&work_page=2')->assertInertia(fn (Assert $page) => $page
        ->where('overview.personal.total', 26)->where('overview.personal.page', 2)->has('overview.personal.items', 1)
        ->has('overview.personal.agenda', 5)->where('overview.personal.agenda.0.title', 'Task 0')
        ->where('overview.personal.month_counts.0.date', $today)->where('overview.personal.month_counts.0.count', 26)
        ->has('overview.portfolio.tasks', 0));
    $this->get('/dashboard?view=mine&work_filter=done')->assertInertia(fn (Assert $page) => $page->has('overview.personal.items', 0)
        ->has('overview.personal.agenda', 5)->where('overview.personal.month_counts.0.count', 26));
    $nextMonth = Carbon::parse($today, 'UTC')->startOfMonth()->addMonth()->format('Y-m');
    $this->get('/dashboard?view=mine&agenda_month='.$nextMonth)->assertInertia(fn (Assert $page) => $page
        ->where('overview.personal.agenda_month', $nextMonth)->has('overview.personal.month_counts', 0)->has('overview.personal.agenda', 5));
    $this->actingAs($other)->get('/dashboard?view=mine')->assertInertia(fn (Assert $page) => $page
        ->has('overview.personal.agenda', 0)->has('overview.personal.month_counts', 0));
    $this->actingAs($user)->get('/dashboard?view=mine&work_mode=board')->assertInertia(fn (Assert $page) => $page->missing('overview.personal.agenda'));
    $this->get('/dashboard?view=mine&work_page=999999999999&assigned_page=999999999999')->assertOk()->assertInertia(fn (Assert $page) => $page->where('overview.assigned_page', 10000));
});
