<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarWindow;
use App\Models\Membership;
use App\Models\User;
use App\Support\WorkspaceCalendar;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Models\Unit;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\CreateTask;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Marketing\Models\Campaign;
use Modules\Sales\Actions\CreateAccount;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('rejects invalid civil dates and calendar windows longer than 42 days', function () {
    $window = new CalendarWindow('2027-02-01', '2027-03-14');

    expect($window->contains('2027-02-01'))->toBeTrue()
        ->and($window->contains('2027-03-14'))->toBeTrue()
        ->and($window->contains('2027-03-15'))->toBeFalse();
    expect(fn () => new CalendarWindow('2027-02-01', '2027-03-15'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CalendarWindow('2027-02-30', '2027-03-08'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CalendarWindow('2027-02-02', '2027-02-01'))->toThrow(InvalidArgumentException::class);
});

it('projects only currently authorized minimal calendar entries with pinned personal timing', function () {
    $this->travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Calendar Studio', 'calendar-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $otherUser = User::factory()->create();
    $other = Membership::create(['organization_id' => $org->id, 'user_id' => $otherUser->id, 'status' => 'active']);
    $foreignOrg = app(OrganizationProvisioning::class)->bootstrap($user, 'Foreign Studio', 'calendar-foreign');
    $foreignOwner = Membership::query()->where('organization_id', $foreignOrg->id)->sole();

    $todos = app(PersonalTodos::class);
    $day = new RecurrenceRule('2027-01-05', 'once');
    $series = $todos->create($org, $owner, 'Open the workshop', 'OWNER NOTES NOT EXPORTED', $day, 'Asia/Kathmandu', '00:15', '01:15');
    $todos->create($org, $other, 'Other member item', 'OTHER NOTES NOT EXPORTED', $day, 'UTC');
    $todos->create($foreignOrg, $foreignOwner, 'Other tenant item', null, $day, 'UTC');
    $todos->create($org, $owner, 'Past the window', null, new RecurrenceRule('2027-01-06', 'once'), 'UTC');

    $account = app(CreateAccount::class)->handle($org, $owner, ['name' => 'Client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => null, 'owner_id' => $owner->id]);
    $project = app(CreateProject::class)->handle($org, $owner, ['account_id' => $account->id, 'contract_id' => null, 'name' => 'Client project', 'manager_id' => $owner->id, 'status' => 'active', 'starts' => '2027-01-01', 'ends' => null, 'currency' => 'XOF']);
    $column = $project->columns()->firstOrFail();
    $taskData = ['column_id' => $column->id, 'phase_id' => null, 'title' => 'Assigned launch task', 'description' => 'TASK DESCRIPTION NOT EXPORTED', 'assignee_id' => $owner->id, 'priority' => 1, 'points' => null, 'starts' => null, 'ends' => '2027-01-05'];
    $task = app(CreateTask::class)->handle($org, $owner, $project, $taskData);
    app(CreateTask::class)->handle($org, $owner, $project, [...$taskData, 'title' => 'Other member task', 'assignee_id' => $other->id]);

    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS']);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Year plan', 'starts' => '2027-01-01', 'ends' => '2027-12-31', 'purpose' => 'Work', 'status' => 'active', 'owner_id' => $owner->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2027, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
    $goal = ['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Owned goal', 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => '2027-01-05', 'level' => 'company'];
    Objective::create($goal);
    Objective::create([...$goal, 'title' => 'Other member goal', 'owner_id' => $other->id]);
    Objective::create([...$goal, 'title' => 'Archived goal', 'archived_at' => now()]);
    $campaign = ['organization_id' => $org->id, 'name' => 'Ready campaign', 'channel' => 'website', 'owner_id' => $owner->id, 'budget' => '987654', 'currency' => 'XOF', 'starts' => '2027-01-05', 'ends' => '2027-01-07', 'status' => 'ready'];
    Campaign::create($campaign);
    Campaign::create([...$campaign, 'name' => 'Draft campaign', 'status' => 'planned']);

    $calendar = app(WorkspaceCalendar::class);
    $window = new CalendarWindow('2027-01-01', '2027-01-05');
    $page = $calendar->read($user, $org, $window, limit: 2);
    expect(array_column($page->entries, 'title'))->toBe(['Assigned launch task', 'Owned goal'])
        ->and($page->next)->not->toBeNull()
        ->and($page->entries[0]->href)->toContain('task='.$task->id)
        ->and($page->entries[0]->occurrenceVersion)->toBeNull()
        ->and($page->entries[1]->occurrenceVersion)->toBeNull();
    $next = $calendar->read($user, $org, $window, $page->next, 2);
    expect(array_column($next->entries, 'title'))->toBe(['Ready campaign', 'Open the workshop'])
        ->and($next->next)->toBeNull()
        ->and($next->entries[0]->occurrenceVersion)->toBeNull()
        ->and($next->entries[1]->occurrenceVersion)->toBe(1)
        ->and($next->entries[1]->href)->toBeNull()
        ->and($next->entries[1]->timezone)->toBe('Asia/Kathmandu')
        ->and($next->entries[1]->date)->toBe('2027-01-05')
        ->and($next->entries[1]->startUtc)->toBe('2027-01-04T18:30:00+00:00')
        ->and($next->entries[1]->endUtc)->toBe('2027-01-04T19:30:00+00:00')
        ->and(json_encode([$page, $next], JSON_THROW_ON_ERROR))->not->toContain('NOT EXPORTED', '987654', 'Other tenant item', 'Draft campaign', 'Archived goal');
    expect(array_column($calendar->read($otherUser, $org, $window)->entries, 'title'))->toBe(['Other member task', 'Other member goal', 'Other member item']);
    expect(fn () => $calendar->read($otherUser, $org, $window, $page->next))->toThrow(InvalidArgumentException::class);
    $task->update(['assignee_id' => null]);
    DB::table('personal_todo_occurrences')->where('series_id', $series)->update(['status' => 'cancelled']);
    expect(array_column($calendar->read($user, $org, $window)->entries, 'title'))->toBe(['Owned goal', 'Ready campaign']);
    $owner->update(['status' => 'invited']);
    expect(fn () => $calendar->read($user, $org, $window))->toThrow(AuthorizationException::class);
});

it('bounds merged pages and keeps query counts flat when the same day overflows', function () {
    $this->travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Calendar Overflow', 'calendar-overflow');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $todos = app(PersonalTodos::class);
    $rule = new RecurrenceRule('2027-01-05', 'once');
    $series = $todos->create($org, $member, 'Due', null, $rule, 'UTC');
    $one = (array) DB::table('personal_todo_occurrences')->where('series_id', $series)->first();
    $base = (array) DB::table('personal_todo_series')->where('id', $series)->first();
    unset($one['id'], $base['id']);
    $calendar = app(WorkspaceCalendar::class);
    $window = new CalendarWindow('2027-01-01', '2027-01-10');
    $collect = function () use ($calendar, $user, $org, $window) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page = $calendar->read($user, $org, $window, limit: 20);

            return [$page, DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
        }
    };
    for ($i = 1; $i < 25; $i++) {
        DB::table('personal_todo_occurrences')->insert([...$one, 'series_id' => DB::table('personal_todo_series')->insertGetId($base)]);
    }
    [$small, $queries] = $collect();
    for ($i = 25; $i < 500; $i++) {
        DB::table('personal_todo_occurrences')->insert([...$one, 'series_id' => DB::table('personal_todo_series')->insertGetId($base)]);
    }
    [$big, $growth] = $collect();
    // Five bounded source queries (including the native learning timetable), plus membership and permissions.
    expect(count($growth))->toBe(count($queries))->toBeLessThanOrEqual(7)
        ->and($big->entries)->toHaveCount(20)
        ->and($big->next)->not->toBeNull()
        ->and($big->entries[0]->kind)->toBe(CalendarKind::Personal)
        ->and(array_column($big->entries, 'id'))->toBe(array_column($small->entries, 'id'))
        ->and(strlen(json_encode($big, JSON_THROW_ON_ERROR)))->toBeLessThan(5000);
    $second = $calendar->read($user, $org, $window, $big->next, 20);
    expect(array_intersect(array_column($big->entries, 'id'), array_column($second->entries, 'id')))->toBe([]);
});

it('serves a private calendar view with civil windows and no private notes', function () {
    $this->travelTo(now()->setDate(2027, 2, 1)->startOfDay());
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Calendar Web', 'calendar-web');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    app(PersonalTodos::class)->create($org, $owner, 'Prepare workshop', 'PRIVATE DETAIL', new RecurrenceRule('2027-02-05', 'once'), 'Asia/Kathmandu', '00:15', '01:15');
    $url = '/work/calendar-web/my-work/calendar';
    $this->get($url)->assertRedirect('/login');
    $this->actingAs($user)->get($url.'?anchor=2027-02-01&view=month')
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('my-work-calendar')
            ->where('first', '2027-02-01')->where('last', '2027-03-14')
            ->where('entries.0.title', 'Prepare workshop')
            ->where('entries.0.date', '2027-02-05')
            ->where('entries.0.occurrenceId', (int) DB::table('personal_todo_occurrences')->where('organization_id', $org->id)->sole()->id)
            ->where('entries.0.occurrenceVersion', 1)
            ->where('googleCalendarAvailable', true)
            ->missing('entries.0.notes')->etc());
    $other = User::factory()->create();
    $otherMember = Membership::create(['organization_id' => $org->id, 'user_id' => $other->id, 'status' => 'active']);
    app(PersonalTodos::class)->create($org, $otherMember, 'Other member task', null, new RecurrenceRule('2027-02-05', 'once'), 'UTC');
    app(PersonalTodos::class)->create($org, $owner, 'Tomorrow', null, new RecurrenceRule('2027-02-06', 'once'), 'UTC');
    $day = $this->get($url.'?anchor=2027-02-05&view=day')->assertOk()->inertiaProps();
    expect($day['first'])->toBe('2027-02-05')
        ->and($day['last'])->toBe('2027-02-05')
        ->and($day['previous'])->toBe('2027-02-04')
        ->and($day['next'])->toBe('2027-02-06')
        ->and(array_column($day['entries'], 'title'))->toBe(['Prepare workshop'])
        ->and($day['entries'][0]['timezone'])->toBe('Asia/Kathmandu')
        ->and($day['entries'][0]['startUtc'])->toBe('2027-02-04T18:30:00+00:00')
        ->and($day['entries'][0]['endUtc'])->toBe('2027-02-04T19:30:00+00:00');
    $this->get($url.'?view=day&anchor=1900-01-01')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('previous', null)->where('first', '1900-01-01')->where('last', '1900-01-01')->etc());
    $this->get($url.'?view=day&anchor=2100-12-31')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('next', null)->where('first', '2100-12-31')->where('last', '2100-12-31')->etc());
    $this->get($url.'?anchor=2027-02-30')->assertUnprocessable();
    $this->get($url.'?anchor[]=2027-02-01')->assertUnprocessable();
    $this->get($url.'?view=bad')->assertUnprocessable();
    $this->get($url.'?cursor=invalid')->assertUnprocessable();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
});

it('rejects cross-view, cross-member, tampered and expired opaque calendar tokens', function () {
    $this->travelTo(now()->setDate(2027, 2, 1)->startOfDay());
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Calendar Pages', 'calendar-pages');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $other = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $other->id, 'status' => 'active']);
    $series = app(PersonalTodos::class)->create($org, $member, 'Due', 'PRIVATE', new RecurrenceRule('2027-02-05', 'once'), 'UTC');
    $one = (array) DB::table('personal_todo_occurrences')->where('series_id', $series)->first();
    $base = (array) DB::table('personal_todo_series')->where('id', $series)->first();
    unset($one['id'], $base['id']);
    for ($i = 1; $i < 102; $i++) {
        DB::table('personal_todo_occurrences')->insert([...$one, 'series_id' => DB::table('personal_todo_series')->insertGetId($base)]);
    }
    $url = '/work/calendar-pages/my-work/calendar?anchor=2027-02-01&view=month';
    $head = $this->actingAs($user)->get($url)->assertOk()->inertiaProps();
    expect($head['entries'])->toHaveCount(100)->and($head['nextPageToken'])->toBeString();
    $token = urlencode($head['nextPageToken']);
    $next = $this->get($url.'&cursor='.$token)->assertOk()->inertiaProps();
    expect($next['entries'])->toHaveCount(2)->and($next['nextPageToken'])->toBeNull()
        ->and(array_intersect(array_column($head['entries'], 'key'), array_column($next['entries'], 'key')))->toBe([]);
    $this->get(str_replace('view=month', 'view=week', $url).'&cursor='.$token)->assertUnprocessable();
    $this->get(str_replace('view=month', 'view=day', $url).'&cursor='.$token)->assertUnprocessable();
    $this->get(str_replace('2027-02-01', '2027-02-02', $url).'&cursor='.$token)->assertUnprocessable();
    $this->get($url.'&cursor='.$token.'x')->assertUnprocessable();
    $this->actingAs($other)->get($url.'&cursor='.$token)->assertUnprocessable();
    $this->travel(21)->minutes();
    $this->actingAs($user)->get($url.'&cursor='.$token)->assertUnprocessable();
});
