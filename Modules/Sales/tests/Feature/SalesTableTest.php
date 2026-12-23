<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('pages filtered Sales contacts in the requested order', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Delivery Studio', 'delivery-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/delivery-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));

    foreach (['Gamma', 'Élise', 'Beta', 'Other'] as $name) {
        post($base.'/sales/contacts', ['name' => $name, 'email' => Str::slug($name).'@'.($name === 'Other' ? 'outside' : 'studio').'.example', 'account_id' => $account])->assertSessionHasNoErrors();
    }
    $contact = Contact::where('name', 'Gamma')->sole();
    $url = $base.'/sales?view=contacts&table='.urlencode((string) json_encode(['search' => 'studio', 'filters' => ['stage' => ['Contact']], 'page' => 2, 'perPage' => 1, 'sort' => ['key' => 'name', 'dir' => 'asc']]));
    get($url)->assertInertia(fn ($page) => $page->where('contactPage.state.total', 3)->where('contactPage.state.page', 2)->has('contactPage.ids', 1)->where('contactPage.ids.0', 'c'.$contact->id)->has('contacts', 1)->where('contacts.0.name', 'Gamma')->missing('duplicateChecks'));

    // Same contacts-only page with the pipeline already initialized. Request
    // stats explicitly because other partial reloads intentionally omit it.
    $budgetHeaders = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia\Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'sales/index',
        'X-Inertia-Partial-Data' => 'contactPage,contacts,leads,quotes,stats',
    ];
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $budgetResponse = get($url, $budgetHeaders);
        $statements = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $budgetResponse->assertOk()
        ->assertJsonPath('props.contactPage.state.total', 3)
        ->assertJsonPath('props.contactPage.state.page', 2)
        ->assertJsonPath('props.contactPage.ids.0', 'c'.$contact->id)
        ->assertJsonCount(1, 'props.contacts')
        ->assertJsonPath('props.contacts.0.name', 'Gamma')
        ->assertJsonCount(0, 'props.leads')
        ->assertJsonCount(0, 'props.quotes')
        ->assertJsonPath('props.stats.open_forecast', '0.00')
        ->assertJsonPath('props.stats.open_opportunities', 0)
        ->assertJsonPath('props.stats.new_enquiries', 0)
        ->assertJsonPath('props.stats.signed_contracts', 0);

    $stats = array_values(array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'open_forecast')
        && str_contains($sql, 'open_opportunities')
        && str_contains($sql, 'new_enquiries')
        && str_contains($sql, 'signed_contracts')));
    $emptyLeadReads = array_values(array_filter($statements, static fn (string $sql): bool => preg_match(
        '/^select\s+\*\s+from\s+["\x60]?(?:opportunities|enquiries)["\x60]?\s+where\b[^;]*\b0\s*=\s*1\b/i',
        $sql,
    ) === 1));

    expect($stats)->toHaveCount(1)
        ->and($emptyLeadReads)->toBe([]);

    foreach (['gamma@studio.example', 'GAMMA@studio.example'] as $i => $address) {
        $latest = Enquiry::create([
            'organization_id' => $org->id, 'owner_id' => $owner->id, 'sender' => 'New name '.$i,
            'channel' => 'email', 'email' => $address, 'status' => 'new',
            'received_at' => now()->subDays(1 - $i), 'needs' => 'Support', 'brief' => ['source' => 'Referral'],
        ]);
    }
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'sales/index', 'X-Inertia-Partial-Data' => 'contactPage,contacts,leads,quotes'];
    $rankedUrl = $base.'/sales?view=contacts&table='.urlencode((string) json_encode([
        'perPage' => 1,
        'sort' => ['key' => 'follow', 'dir' => 'desc'],
    ]));
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $ranked = get($rankedUrl, $headers);
        $statements = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $ranked->assertOk()->assertJsonPath('props.contactPage.state.total', 4)
        ->assertJsonPath('props.contactPage.counts.e'.$latest->id, 2)
        ->assertJsonPath('props.contactPage.state.facets.source', [
            ['value' => 'Account contact', 'count' => 3],
            ['value' => 'Referral', 'count' => 1],
        ])
        ->assertJsonPath('props.contactPage.state.facets.stage', [
            ['value' => 'Contact', 'count' => 3],
            ['value' => 'New', 'count' => 1],
        ])
        ->assertJsonCount(1, 'props.leads')->assertJsonCount(0, 'props.contacts')
        ->assertJsonPath('props.leads.0.name', 'New name 1')->assertJsonMissingPath('props.accounts');

    $groups = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'grouping sets'));
    $rankReads = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'partition by address_key'));
    $sharedPage = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'with filtered as materialized'));
    $postgres = DB::getDriverName() === 'pgsql';
    expect($groups)->toHaveCount($postgres ? 1 : 0)
        ->and($sharedPage)->toHaveCount($postgres ? 1 : 0)
        ->and($rankReads)->toHaveCount($postgres ? 2 : 5);

    $filtered = ['filters' => ['stage' => ['Contact']], 'search' => 'studio', 'sort' => ['key' => 'name', 'dir' => 'asc'], 'perPage' => 1];
    $contactUrl = static fn (array $state): string => $base.'/sales?view=contacts&table='.urlencode(json_encode($state, JSON_THROW_ON_ERROR));
    $end = get($contactUrl($filtered + ['page' => PHP_INT_MAX]), $headers)->assertOk()
        ->assertJsonPath('props.contactPage.state.page', 2)
        ->assertJsonPath('props.contactPage.state.total', 2)
        ->assertJsonCount(1, 'props.contactPage.ids');
    expect($end->json('props.contactPage'))->toBe(get($contactUrl($filtered + ['page' => 2]), $headers)->assertOk()->json('props.contactPage'));
    get($contactUrl(array_replace($filtered, ['search' => '%_', 'page' => 999])), $headers)->assertOk()
        ->assertJsonPath('props.contactPage.state.total', 0)
        ->assertJsonPath('props.contactPage.state.page', 1)
        ->assertJsonPath('props.contactPage.ids', [])
        ->assertJsonPath('props.contactPage.counts', [])
        ->assertJsonPath('props.contactPage.state.facets', $ranked->json('props.contactPage.state.facets'));
    get($base.'/sales?view=contacts', array_merge($headers, ['X-Inertia-Partial-Data' => 'duplicateChecks']))
        ->assertOk()->assertJsonMissingPath('props.duplicateChecks');
});

it('keeps contact register totals scoped and excludes closed forecast', function () {
    $user = User::factory()->create();
    $organization = app(OrganizationProvisioning::class)->bootstrap($user, 'Sales totals', 'sales-totals');
    $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other sales', 'other-sales');
    foreach ([$organization, $other] as $org) {
        $owner = Membership::query()->where('organization_id', $org->id)->sole();
        $pipeline = app(EnsureDefaultPipeline::class)->handle($org);
        $stages = PipelineStage::query()->where('pipeline_id', $pipeline->id)->pluck('id', 'name');
        $account = Account::create(['organization_id' => $org->id, 'owner_id' => $owner->id, 'name' => 'Client', 'kind' => 'client', 'status' => 'active']);
        foreach (['Discovery' => '123.4567', 'Won' => '999.0000', 'Lost' => '444.0000'] as $stage => $forecast) {
            Opportunity::create([
                'organization_id' => $org->id, 'account_id' => $account->id, 'owner_id' => $owner->id,
                'stage_id' => $stages[$stage], 'title' => $stage, 'needs' => '', 'outputs' => '',
                'forecast' => $forecast, 'currency' => 'XOF',
            ]);
        }
        foreach (['new', 'lost'] as $status) {
            Enquiry::create([
                'organization_id' => $org->id, 'owner_id' => $owner->id,
                'sender' => 'Lead', 'channel' => 'email', 'status' => $status,
                'received_at' => now(), 'needs' => 'Support', 'email' => 'lead@example.test',
            ]);
        }
        Contract::create(['organization_id' => $org->id, 'account_id' => $account->id,
            'reference' => 'TEST-'.$org->id, 'starts' => today(), 'signed_at' => now()]);
    }

    actingAs($user);
    get('/work/sales-totals/sales?view=contacts')->assertOk();
    get('/work/sales-totals/sales?view=contacts', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia\Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'sales/index',
        'X-Inertia-Partial-Data' => 'stats',
    ])->assertOk()
        ->assertJsonPath('props.stats.open_forecast', '123.46')
        ->assertJsonPath('props.stats.open_opportunities', 1)
        ->assertJsonPath('props.stats.new_enquiries', 1)
        ->assertJsonPath('props.stats.signed_contracts', 1);
});

it('keeps grouped facet semantics for null values, filters and empty registers', function () {
    $projectRow = static fn (int $id, string $name, ?string $source, ?string $owner, string $stage) => DB::query()
        ->selectRaw('cast(? as integer) as id, cast(? as text) as name, cast(? as text) as source,
            cast(? as text) as owner, cast(? as text) as stage', [$id, $name, $source, $owner, $stage]);
    $rows = $projectRow(1, 'Alpha', null, '1', 'Contact')
        ->unionAll($projectRow(2, 'Beta', 'Referral', null, 'New'))
        ->unionAll($projectRow(3, 'Alpine', null, null, 'Contact'));
    $index = DB::query()->fromSub($rows, 'fixture');
    $fields = ['source', 'owner', 'stage'];
    $query = request()->query;
    $before = $query->all();
    $query->set('table', json_encode([
        'search' => 'alp',
        'filters' => ['stage' => ['Contact']],
        'page' => 2,
        'perPage' => 1,
        'sort' => ['key' => 'name', 'dir' => 'asc'],
    ], JSON_THROW_ON_ERROR));
    try {
        $fallback = TableQuery::page($index, ['name'], $fields, 'id');
        $batched = TableQuery::page($index, ['name'], $fields, 'id', batchFacets: true);
        expect($batched)->toBe($fallback)
            ->and($batched['ids'])->toBe(['3'])
            ->and($batched['state']['total'])->toBe(2)
            ->and($batched['state']['facets']['source'])->toBe([
                ['value' => '', 'count' => 2],
                ['value' => 'Referral', 'count' => 1],
            ])
            ->and($batched['state']['facets']['owner'])->toBe([
                ['value' => '', 'count' => 2],
                ['value' => '1', 'count' => 1],
            ]);

        $ties = DB::query()->fromSub($projectRow(1, 'Alpha', 'Referral', '1', 'Contact')->unionAll($projectRow(2, 'Alpine', 'referral', '1', 'Contact')), 'fixture');
        expect(TableQuery::page($ties, ['name'], $fields, 'id', batchFacets: true))->toBe(TableQuery::page($ties, ['name'], $fields, 'id'));

        $empty = (clone $index)->whereRaw('1 = 0');
        $emptyFallback = TableQuery::page($empty, ['name'], $fields, 'id');
        $emptyBatch = TableQuery::page($empty, ['name'], $fields, 'id', batchFacets: true);
        expect($emptyBatch)->toEqual($emptyFallback)
            ->and($emptyBatch['ids'])->toBe([])
            ->and($emptyBatch['state']['total'])->toBe(0)
            ->and($emptyBatch['state']['facets'])->toBe(['source' => [], 'owner' => [], 'stage' => []]);
    } finally {
        $query->replace($before);
    }
});
