<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Models\BoardColumn;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Sales\Models\Account;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('reuses only the matching delivery summary and batches only the two portfolio facets', function (): void {
    $user = User::factory()->create(['name' => 'Portfolio lead']);
    $org = app(BootstrapOrganization::class)->handle($user, 'Portfolio scope', 'portfolio-scope');
    $actor = $org->memberships()->sole();
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Scoped customer', 'kind' => 'client', 'status' => 'active']);
    $projects = [];
    foreach (['Discover', 'Develop', 'Complete'] as $index => $stage) {
        $projects[] = Project::create([
            'organization_id' => $org->id, 'account_id' => $account->id, 'code' => 'SCOPE-'.$index,
            'name' => 'Local '.$stage, 'manager_id' => $actor->id, 'status' => $stage === 'Complete' ? 'completed' : 'active',
            'starts' => today()->toDateString(), 'currency' => 'XOF', 'stage' => $stage, 'client_access' => $stage === 'Develop',
        ]);
    }
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign scope', 'foreign-scope');
    $foreignActor = $foreign->memberships()->sole();
    $foreignAccount = Account::create(['organization_id' => $foreign->id, 'name' => 'Foreign customer', 'kind' => 'client', 'status' => 'active']);
    $foreignProject = Project::create([
        'organization_id' => $foreign->id, 'account_id' => $foreignAccount->id, 'code' => 'FOREIGN-1',
        'name' => 'Foreign project sentinel', 'manager_id' => $foreignActor->id, 'status' => 'active',
        'starts' => today()->toDateString(), 'currency' => 'XOF', 'stage' => 'Develop', 'client_access' => true,
    ]);

    actingAs($user);
    get('/work/'.$org->slug.'/delivery?project='.$foreignProject->id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index'))->assertDontSee('Foreign project sentinel');
    $read = function (array $outer, array $table): array {
        $url = '/work/portfolio-scope/delivery?'.http_build_query($outer + ['table' => json_encode($table, JSON_THROW_ON_ERROR)]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = get($url);
            $statements = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $queries = array_values(array_filter(array_map(
            static fn (string $sql): string => strtolower(str_replace(['"', chr(96)], '', $sql)),
            $statements,
        ), static fn (string $sql): bool => str_contains($sql, 'from projects as p') && str_contains($sql, ') as register_rows')));

        return [$response, $queries];
    };
    $hasCount = static fn (array $queries): array => array_filter($queries, static fn (string $sql): bool => str_starts_with($sql, 'select count(*) as aggregate '));
    $facetReads = static fn (array $queries): array => array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'count(*) as matches'));
    $grouped = static fn (array $queries): array => array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'grouping sets ((stage), (lead))'));

    [$all, $queries] = $read([], ['page' => PHP_INT_MAX, 'perPage' => 2, 'search' => '   ']);
    $all->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')
        ->where('portfolioPage.summary.total', fn ($n): bool => (int) $n === 3)
        ->where('portfolioPage.state.total', 3)
        ->where('portfolioPage.state.page', 2)->where('portfolioPage.ids', [(string) $projects[2]->id])
        ->where('portfolioPage.state.facets.stage', [
            ['value' => 'Complete', 'count' => 1],
            ['value' => 'Develop', 'count' => 1],
            ['value' => 'Discover', 'count' => 1],
        ])
        ->where('portfolioPage.state.facets.lead', [['value' => 'Portfolio lead', 'count' => 3]]))
        ->assertDontSee('Foreign project sentinel');
    expect($hasCount($queries))->toBe([])
        ->and($facetReads($queries))->toHaveCount(DB::getDriverName() === 'pgsql' ? 1 : 2)
        ->and($grouped($queries))->toHaveCount(DB::getDriverName() === 'pgsql' ? 1 : 0);

    foreach ([
        [['stage' => 'Develop'], [], 1],
        [['filter' => 'shared'], [], 1],
        [[], ['filters' => ['stage' => ['Develop']]], 3],
        [[], ['search' => 'Local Develop'], 3],
    ] as [$outer, $table, $facetTotal]) {
        [$one, $filtered] = $read($outer, $table);
        $one->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('portfolioPage.summary.total', fn ($n): bool => (int) $n === 3)
            ->where('portfolioPage.state.total', 1)
            ->where('portfolioPage.ids', [(string) $projects[1]->id])
            ->where('portfolioPage.state.facets.lead', [['value' => 'Portfolio lead', 'count' => $facetTotal]]));
        expect($hasCount($filtered))->toHaveCount(1);
    }

    [$empty, $queries] = $read([], ['search' => '%_', 'page' => 99]);
    $empty->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('portfolioPage.state.total', 0)->where('portfolioPage.state.page', 1)
        ->where('portfolioPage.ids', [])->where('portfolioPage.state.facets.lead', [['value' => 'Portfolio lead', 'count' => 3]]));
    expect($hasCount($queries))->toHaveCount(1);

    // Non-owner My projects must retain its independently filtered count.
    $staff = User::factory()->create(['name' => 'Portfolio staff']);
    app(OrganizationProvisioning::class)->addMember($org, $staff, 'Portfolio staff', 'member', $actor);
    $staffMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $staff->id)->sole();
    $projects[0]->update(['manager_id' => $staffMember->id]);
    $board = BoardColumn::create(['organization_id' => $org->id, 'project_id' => $projects[1]->id, 'name' => 'To do', 'position' => 1]);
    Task::create(['organization_id' => $org->id, 'project_id' => $projects[1]->id, 'column_id' => $board->id, 'title' => 'Assigned synthetic task', 'assignee_id' => $staffMember->id, 'priority' => 2, 'position' => 1]);
    actingAs($staff);
    [$mine, $mineQueries] = $read(['view' => 'mine'], []);
    $mine->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canManage', false)->where('portfolioPage.summary.total', fn ($n): bool => (int) $n === 3)
        ->where('portfolioPage.state.total', 2)
        ->where('portfolioPage.ids', [(string) $projects[0]->id, (string) $projects[1]->id]));
    expect($hasCount($mineQueries))->toHaveCount(1);
});

it('keeps exact portfolio facet fallback for natural-sort ties and empty input', function (): void {
    $row = static fn (int $id, ?string $lead) => DB::query()
        ->selectRaw("cast(? as integer) as id, cast(? as text) as lead, 'Develop' as stage", [$id, $lead]);
    $index = DB::query()->fromSub($row(1, 'Lead')->unionAll($row(2, 'lead'))->unionAll($row(3, null)), 'fixture');
    $original = TableQuery::page($index, ['id'], ['stage', 'lead'], 'id');
    $grouped = TableQuery::page($index, ['id'], ['stage', 'lead'], 'id', batchFacets: true, unfilteredTotal: 3);
    expect($grouped)->toEqual($original)
        ->and($grouped['state']['facets']['lead'][0])->toBe(['value' => '', 'count' => 1]);
    $empty = (clone $index)->whereRaw('1 = 0');
    $zero = TableQuery::page($empty, ['id'], ['stage', 'lead'], 'id', batchFacets: true, unfilteredTotal: 0);
    expect($zero['state']['total'])->toBe(0)
        ->and($zero['state']['facets'])->toBe(['stage' => [], 'lead' => []]);
});

it('uses the already counted zero for a genuinely empty organization register', function (): void {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Empty portfolio', 'empty-portfolio');
    actingAs($user);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $response = get('/work/'.$org->slug.'/delivery');
        $statements = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('portfolioPage.summary.total', fn ($n): bool => (int) $n === 0)
        ->where('portfolioPage.state.total', 0)->where('portfolioPage.state.page', 1)
        ->where('portfolioPage.ids', []));
    $duplicate = array_filter($statements, static function (string $sql): bool {
        $sql = strtolower(str_replace(['"', chr(96)], '', $sql));

        return str_starts_with($sql, 'select count(*) as aggregate ') && str_contains($sql, 'from projects as p') && str_contains($sql, ') as register_rows');
    });
    expect($duplicate)->toBe([]);
    get('/work/'.$org->slug.'/delivery?view=board')->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')->where('projectId', ''));
});
