<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Strategy\NullPersonalGoalLinks;
use App\Contracts\Strategy\PersonalGoalLinks;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

uses(TestCase::class, RefreshDatabase::class);

it('creates a standalone recurring item with stable dates and private owner scope', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Personal Work', 'personal-work');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $otherUser = User::factory()->create();
    $other = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $otherUser->id, 'status' => 'active']);
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $id = $service->create($org, $owner, 'Read project notes', 'Private', new RecurrenceRule('2027-01-01', 'daily', count: 3), 'UTC');
    expect(DB::table('projects')->where('organization_id', $org->id)->count())->toBe(0)
        ->and(DB::table('tasks')->where('organization_id', $org->id)->count())->toBe(0);
    $first = $service->list($org, $owner, '2027-01-01', '2027-01-10');
    expect(array_column($first['items'], 'due_on'))->toBe(['2027-01-01', '2027-01-02', '2027-01-03'])
        ->and($service->list($org, $other, '2027-01-01', '2027-01-10')['items'])->toBe([]);
    $service->materialize($id, $org->id, '2027-02-01');
    $service->materialize($id, $org->id, '2027-02-01');
    expect(DB::table('personal_todo_occurrences')->where('series_id', $id)->count())->toBe(3);
    $occurrence = $first['items'][0]['id'];
    expect(fn () => $service->setStatus($org, $other, $occurrence, 1, 'done'))->toThrow(NotFoundHttpException::class);
    $service->setStatus($org, $owner, $occurrence, 1, 'done');
    expect(DB::table('personal_todo_occurrences')->where('id', $occurrence)->value('status'))->toBe('done')
        ->and(DB::table('personal_todo_occurrences')->where('id', $occurrence)->value('completed_at'))->not->toBeNull();
    expect(fn () => $service->setStatus($org, $owner, $occurrence, 1, 'todo'))->toThrow(ValidationException::class);
});

it('rejects a forged occurrence owner at the database boundary', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Integrity', 'personal-integrity');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $otherUser = User::factory()->create();
    $other = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $otherUser->id, 'status' => 'active']);
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $id = $service->create($org, $owner, 'Item', null, new RecurrenceRule('2027-01-01', 'once'), 'UTC');
    expect(fn () => DB::transaction(fn () => DB::table('personal_todo_occurrences')->where('series_id', $id)->update(['owner_membership_id' => $other->id])))->toThrow(QueryException::class);
    $foreign = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Foreign', 'personal-foreign');
    $foreignOwner = Membership::query()->where('organization_id', $foreign->id)->sole();
    expect(fn () => DB::transaction(fn () => DB::table('personal_todo_occurrences')->where('series_id', $id)->update(['owner_membership_id' => $foreignOwner->id])))->toThrow(QueryException::class)
        ->and(fn () => $service->list($org, $foreignOwner, '2027-01-01', '2027-01-02'))->toThrow(AuthorizationException::class);
});

it('permits an accessible project link without copying or updating shared tasks', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Linked Project', 'linked-project');
    $founder = Membership::query()->where('organization_id', $org->id)->sole();
    $leadUser = User::factory()->create();
    $lead = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $leadUser->id, 'status' => 'active']);
    $outsider = Membership::query()->create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    actingAs($user);
    post('/work/linked-project/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post('/work/linked-project/delivery/desk/projects', ['name' => 'Shared project', 'account_id' => $account, 'manager_id' => $lead->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $project = DB::table('projects')->where('organization_id', $org->id)->first();
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $rule = new RecurrenceRule('2027-01-01', 'once');
    expect(fn () => $service->create($org, $outsider, 'Task', null, $rule, 'UTC', project: (int) $project->id))->toThrow(ValidationException::class);
    $service->create($org, $lead, 'Task', null, $rule, 'UTC', project: (int) $project->id);
    $item = $service->list($org, $lead, '2027-01-01', '2027-01-02')['items'][0];
    expect($item['project'])->toBe(['id' => (int) $project->id, 'label' => 'Shared project']);
    DB::table('projects')->where('id', $project->id)->update(['manager_id' => $founder->id]);
    DB::table('project_members')->where('project_id', $project->id)->where('member_id', $lead->id)->delete();
    $item = $service->list($org, $lead, '2027-01-01', '2027-01-02')['items'][0];
    expect($item['project'])->toBeNull()->and($item['project_unavailable'])->toBeTrue();
    $service->setStatus($org, $lead, $item['id'], $item['version'], 'done');
    expect(DB::table('tasks')->where('project_id', $project->id)->count())->toBe(0);
});

it('retains completed and explicitly skipped dates while revising only future generated work', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Revision', 'personal-revision');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $id = $service->create($org, $owner, 'Original', null, new RecurrenceRule('2027-01-01', 'daily', count: 6), 'UTC');
    $items = $service->list($org, $owner, '2027-01-01', '2027-01-10')['items'];
    $service->setStatus($org, $owner, $items[1]['id'], 1, 'done');
    $service->setStatus($org, $owner, $items[2]['id'], 1, 'skipped');
    $service->editOccurrence($org, $owner, $items[3]['id'], 1, 'Moved', '2027-01-07');
    $service->reviseFuture($org, $owner, $id, 1, 'Changed', null, new RecurrenceRule('2027-01-02', 'daily', 2, count: 3));
    $rows = DB::table('personal_todo_occurrences')->where('series_id', $id)->orderBy('occurrence_on')->get()->keyBy('occurrence_on');
    expect($rows['2027-01-02']->status)->toBe('done')->and($rows['2027-01-02']->title)->toBe('Original')
        ->and($rows['2027-01-03']->status)->toBe('skipped')
        ->and($rows['2027-01-04']->title)->toBe('Moved')->and($rows['2027-01-04']->due_on)->toBe('2027-01-07')
        ->and($rows['2027-01-05']->status)->toBe('cancelled')
        ->and($rows['2027-01-06']->title)->toBe('Changed')->and((int) $rows['2027-01-06']->id)->toBe($items[5]['id']);
    $service->reviseFuture($org, $owner, $id, 2, 'Restored', null, new RecurrenceRule('2027-01-02', 'daily', count: 5));
    $restored = DB::table('personal_todo_occurrences')->where('series_id', $id)->where('occurrence_on', '2027-01-05')->first();
    expect($restored->title)->toBe('Restored')->and($restored->status)->toBe('todo')->and((int) $restored->id)->toBe($items[4]['id']);
    expect(fn () => $service->reviseFuture($org, $owner, $id, 1, 'Stale', null, new RecurrenceRule('2027-01-02', 'once')))->toThrow(ValidationException::class);
});

it('catches up in bounded scheduler batches and never generates for inactive owners', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Scheduler', 'personal-scheduler');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $series = $service->create($org, $owner, 'Recurring', null, new RecurrenceRule('2027-01-01', 'daily'), 'UTC');
    expect(DB::table('personal_todo_occurrences')->where('series_id', $series)->count())->toBe(43);
    travelTo(now()->setDate(2027, 5, 1)->startOfDay());
    $owner->update(['status' => 'inactive']);
    expect(Artisan::call('personal-todos:materialize'))->toBe(0);
    expect(DB::table('personal_todo_occurrences')->where('series_id', $series)->count())->toBe(43);
    $owner->update(['status' => 'active']);
    expect(Artisan::call('personal-todos:materialize'))->toBe(0);
    expect(DB::table('personal_todo_occurrences')->where('series_id', $series)->count())->toBe(134);
    expect(Artisan::call('personal-todos:materialize'))->toBe(0);
    expect(DB::table('personal_todo_occurrences')->where('series_id', $series)->count())->toBe(163);
    expect(Artisan::call('personal-todos:materialize'))->toBe(0);
    expect(DB::table('personal_todo_occurrences')->where('series_id', $series)->count())->toBe(163);
});

it('paginates private work with stable query counts regardless of history size', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Scale', 'personal-scale');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $series = $service->create($org, $owner, 'Original', 'Private note', new RecurrenceRule('2027-01-01', 'daily', count: 25), 'UTC');
    $measure = function () use ($service, $org, $owner) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $service->list($org, $owner, '2027-01-01', '2027-02-01');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($result['items'])->toHaveCount(25)
            ->and(json_encode($result, JSON_THROW_ON_ERROR))->not->toContain('Private note');

        return [$result['total'], $queries];
    };
    [$initial, $queries] = $measure();
    expect($initial)->toBe(25)->and($queries)->toBeLessThan(30);
    $rows = [];
    for ($i = 1; $i <= 475; $i++) {
        $rows[] = [
            'organization_id' => $org->id, 'owner_membership_id' => $owner->id, 'series_id' => $series,
            'occurrence_on' => now('UTC')->subDays($i)->toDateString(), 'due_on' => '2027-01-01',
            'title' => 'Rescheduled history', 'notes' => 'Private note', 'timezone' => 'UTC', 'series_version' => 1,
        ];
    }
    foreach (array_chunk($rows, 50) as $chunk) {
        DB::table('personal_todo_occurrences')->insert($chunk);
    }
    [$total, $largeQueries] = $measure();
    expect($total)->toBe(500)->and($largeQueries)->toBe($queries);
});

it('stops an archived series without losing completed or explicitly changed history', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Stop', 'personal-stop');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $id = $service->create($org, $owner, 'Recurring', null, new RecurrenceRule('2027-01-01', 'daily'), 'UTC');
    $items = $service->list($org, $owner, '2027-01-01', '2027-01-03')['items'];
    $service->setStatus($org, $owner, $items[0]['id'], 1, 'done');
    $service->editOccurrence($org, $owner, $items[1]['id'], 1, 'Keep', '2027-01-04');
    $service->stopSeries($org, $owner, $id, 1);
    expect(DB::table('personal_todo_series')->where('id', $id)->value('archived_at'))->not->toBeNull()
        ->and(DB::table('personal_todo_occurrences')->where('id', $items[0]['id'])->value('status'))->toBe('done')
        ->and(DB::table('personal_todo_occurrences')->where('id', $items[1]['id'])->value('title'))->toBe('Keep')
        ->and(DB::table('personal_todo_occurrences')->where('id', $items[2]['id'])->value('status'))->toBe('cancelled');
    travelTo(now()->setDate(2027, 5, 1)->startOfDay());
    expect($service->materialize($id, $org->id, '2027-06-01'))->toBe(0);
});

it('rejects excessive historical and future anchors using the pinned local day', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Window', 'personal-window');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(Carbon::parse('2027-02-01 01:00:00', 'UTC'));
    // Los Angeles is still January 31. January 1 is exactly thirty days earlier.
    $id = $service->create($org, $owner, 'Bounded', null, new RecurrenceRule('2027-01-01', 'daily'), 'America/Los_Angeles');
    expect($id)->toBeGreaterThan(0)
        ->and(fn () => $service->create($org, $owner, 'Ancient', null, new RecurrenceRule('2026-12-31', 'daily'), 'America/Los_Angeles'))->toThrow(ValidationException::class)
        ->and(fn () => $service->create($org, $owner, 'Far future', null, new RecurrenceRule('2030-01-01', 'once'), 'America/Los_Angeles'))->toThrow(ValidationException::class);
});

it('does not require a Strategy table or provider to create standalone personal work', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Optional strategy', 'optional-strategy');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    app()->instance(PersonalGoalLinks::class, new NullPersonalGoalLinks);
    $service = app(PersonalTodos::class);
    travelTo(now()->setDate(2027, 1, 1)->startOfDay());
    $rule = new RecurrenceRule('2027-01-01', 'once');
    foreach (['personal_todo_series', 'personal_todo_occurrences'] as $table) {
        expect(array_column(Schema::getForeignKeys($table), 'foreign_table'))->not->toContain('strategic_contributions');
    }
    expect($service->create($org, $owner, 'Standalone', null, $rule, 'UTC'))->toBeGreaterThan(0)
        ->and(fn () => $service->create($org, $owner, 'Invalid link', null, $rule, 'UTC', contribution: 1))->toThrow(ValidationException::class);
});

it('validates civil date inputs and bounds reschedules without changing historical identity', function () {
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Civil dates', 'personal-dates');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $service = app(PersonalTodos::class);
    travelTo(Carbon::parse('2027-02-01 01:00:00', 'UTC'));
    $series = $service->create($org, $owner, 'Task', null, new RecurrenceRule('2027-01-31', 'once'), 'America/Los_Angeles');
    $item = $service->list($org, $owner, '2027-01-31', '2027-02-01')['items'][0];
    foreach (['0000-01-01', '2027-02-30', 'not-a-date', '2026-12-31', '2029-01-01'] as $date) {
        expect(fn () => $service->editOccurrence($org, $owner, $item['id'], $item['version'], 'Task', $date))->toThrow(ValidationException::class);
    }
    foreach (['0000-01-01', '2027-02-30', 'not-a-date'] as $date) {
        expect(fn () => $service->list($org, $owner, $date, '2027-02-01'))->toThrow(ValidationException::class);
    }
    $service->editOccurrence($org, $owner, $item['id'], $item['version'], 'Moved', '2027-01-01');
    $row = DB::table('personal_todo_occurrences')->where('series_id', $series)->first();
    expect($row->due_on)->toBe('2027-01-01')->and($row->occurrence_on)->toBe('2027-01-31');
});
