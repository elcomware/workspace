<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Database\Seeders\FinanceDatabaseSeeder;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(TestCase::class);

beforeEach(function () {
    // Measure real committed requests, rather than bypassing caches in a test transaction.
    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:');
    expect(Artisan::call('migrate', ['--no-interaction' => true]))->toBe(0);
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: User, 1: Organization, 2: Membership, 3: int, 4: array<int, int>} */
function pageBooks(string $slug = 'page-studio'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, ucfirst($slug), $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $entityId = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $ids = LedgerAccount::query()->where('legal_entity_id', $entityId)->pluck('id', 'code')->all();
    app(PostJournalEntry::class)->handle($org, $actor, [
        'legal_entity_id' => $entityId, 'transaction_date' => now()->toDateString(), 'journal' => 'BQ', 'description' => 'Opening deposit', 'currency' => 'XOF',
        'lines' => [['ledger_account_id' => ($ids['521'] ?? 0), 'debit' => '500000', 'credit' => 0], ['ledger_account_id' => ($ids['101'] ?? 0), 'debit' => 0, 'credit' => '500000']],
    ]);

    return [$founder, $org, $actor, $entityId, $ids];
}

it('renders every finance section with fewer than thirty queries', function (string $section) {
    [$founder, $org] = pageBooks();
    actingAs($founder)->get("/work/{$org->slug}/finance?section=overview")->assertOk();

    DB::enableQueryLog();
    actingAs($founder)->get("/work/{$org->slug}/finance?section={$section}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component(match ($section) {
            'overview' => 'finance/index',
            'banking' => 'finance/banking',
            default => 'finance/books',
        })->where('section', $section)->has('data')->has('entity')->has('rules'));
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBeLessThan(30, "{$section} ran {$count} queries");
})->with(['overview', 'banking', 'journals', 'ledger', 'trial-balance', 'chart', 'assets', 'periods']);

it('selects the bounded finance page family from the normalized section', function () {
    [$founder, $org, , $entity] = pageBooks();
    $base = "/work/{$org->slug}/finance?entity={$entity}";
    foreach ([
        '' => ['finance/index', 'overview'],
        'overview' => ['finance/index', 'overview'],
        'unrecognized' => ['finance/index', 'overview'],
        'banking' => ['finance/banking', 'banking'],
        'invoices' => ['finance/invoices', 'invoices'],
        'journals' => ['finance/books', 'journals'],
        'ledger' => ['finance/books', 'ledger'],
        'trial-balance' => ['finance/books', 'trial-balance'],
        'chart' => ['finance/books', 'chart'],
        'assets' => ['finance/books', 'assets'],
        'periods' => ['finance/books', 'periods'],
        'reports' => ['finance/income-report', 'reports'],
    ] as $requested => [$component, $section]) {
        $url = $requested === '' ? $base : $base.'&section='.$requested;
        actingAs($founder)->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component)
                ->where('section', $section)->where('entity.id', $entity)->has('data')->has('rules'));
    }
    // Same-family partial requests can fetch just fresh section data; stale
    // component names must receive the complete destination page instead.
    foreach (['journals', 'ledger', 'assets'] as $section) {
        $url = $base.'&section='.$section;
        actingAs($founder)->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) hash_file('xxh128', public_path('build/manifest.json')), 'X-Inertia-Partial-Component' => 'finance/books', 'X-Inertia-Partial-Data' => 'data'])
            ->assertOk()->assertJsonPath('component', 'finance/books')->assertJsonStructure(['props' => ['data']]);
    }
    foreach (['finance/index', 'finance/reports'] as $source) {
        actingAs($founder)->get($base.'&section=reports&view=income', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) hash_file('xxh128', public_path('build/manifest.json')), 'X-Inertia-Partial-Component' => $source, 'X-Inertia-Partial-Data' => 'data'])
            ->assertOk()->assertJsonPath('component', 'finance/income-report')->assertJsonPath('props.entity.id', $entity)
            ->assertJsonPath('props.data.reportView', 'income')->assertJsonStructure(['props' => ['data', 'rules']]);
    }
    actingAs($founder)->get($base.'&section=reports&view=balance', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) hash_file('xxh128', public_path('build/manifest.json')), 'X-Inertia-Partial-Component' => 'finance/income-report', 'X-Inertia-Partial-Data' => 'data'])
        ->assertOk()->assertJsonPath('component', 'finance/reports')->assertJsonPath('props.entity.id', $entity)
        ->assertJsonPath('props.data.reportView', 'balance')->assertJsonStructure(['props' => ['data', 'rules']]);
});

it('refuses writes from a member without finance management and from another organisation', function () {
    [$founder, $org, , , $ids] = pageBooks();
    $reader = User::factory()->create();
    $reader->forceFill(['email_verified_at' => now()])->save();
    Membership::query()->create(['organization_id' => $org->id, 'user_id' => $reader->id, 'role' => 'member', 'status' => 'active']);
    $outsider = User::factory()->create();
    app(BootstrapOrganization::class)->handle($outsider, 'Outsider', 'outsider-co', 'XOF');

    $body = ['date' => now()->toDateString(), 'journal' => 'OD', 'description' => 'Nope', 'mode' => 'post', 'lines' => [
        ['account_id' => ($ids['521'] ?? 0), 'debit' => '10', 'credit' => '0'], ['account_id' => ($ids['101'] ?? 0), 'debit' => '0', 'credit' => '10'],
    ]];
    actingAs($reader)->post("/work/{$org->slug}/finance/entries", $body)->assertForbidden();
    actingAs($outsider)->post("/work/{$org->slug}/finance/entries", $body)->assertNotFound();
    actingAs($outsider)->get("/work/{$org->slug}/finance?section=journals")->assertNotFound();
    actingAs($reader)->get("/work/{$org->slug}/finance?section=reports&view=income")->assertForbidden();
    actingAs($outsider)->get("/work/{$org->slug}/finance?section=reports&view=income")->assertNotFound();
    expect(JournalEntry::query()->where('description', 'Nope')->exists())->toBeFalse();

    actingAs($founder)->post("/work/{$org->slug}/finance/entries", $body)->assertRedirect();
    expect(JournalEntry::query()->where('description', 'Nope')->where('status', 'posted')->exists())->toBeTrue();
});

it('does not show the books of one organisation in another', function () {
    [$founder, $org] = pageBooks('first-co');
    [$other, $otherOrg] = pageBooks('second-co');
    $entry = JournalEntry::query()->where('organization_id', $otherOrg->id)->firstOrFail();

    actingAs($founder)->post("/work/{$org->slug}/finance/entries/{$entry->id}/reverse", ['date' => now()->toDateString()])->assertStatus(404);
    expect(JournalEntry::query()->where('reversal_of_id', $entry->id)->exists())->toBeFalse();
    expect($other->id)->not->toBe($founder->id);
});

it('seeds the demo books twice without duplicating anything', function () {
    [, $org] = pageBooks('demo-co');
    DB::table('organizations')->where('id', $org->id)->update(['slug' => 'elcomware-studio', 'name' => 'Elcomware Studio']);
    expect(Artisan::call('db:seed', ['--class' => FinanceDatabaseSeeder::class]))->toBe(0);
    $first = [DB::table('journal_entries')->count(), DB::table('invoices')->count(), DB::table('ledger_accounts')->count()];
    expect(Artisan::call('db:seed', ['--class' => FinanceDatabaseSeeder::class]))->toBe(0);
    $second = [DB::table('journal_entries')->count(), DB::table('invoices')->count(), DB::table('ledger_accounts')->count()];

    expect($second)->toBe($first)->and($first[0])->toBeGreaterThan(5);
});

it('loads the legacy billing book only on the four legacy report views', function () {
    [$founder, $org, , $entity] = pageBooks();
    $base = "/work/{$org->slug}/finance?section=reports&entity={$entity}&from=2026-01-01&to=2026-01-31&as_at=2026-01-31";
    actingAs($founder)->get($base)->assertOk();
    foreach (['', 'income', 'balance', 'cash-flow', 'bogus'] as $view) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $selected = in_array($view, ['balance', 'cash-flow'], true) ? $view : 'income';
            $component = $selected === 'income' ? 'finance/income-report' : 'finance/reports';
            actingAs($founder)->get($view === '' ? $base : $base.'&view='.$view)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component)->where('section', 'reports')
                    ->where('entity.id', $entity)->where('today', now()->toDateString())
                    ->where('data.reportView', $selected)->missing('data.billing'));
            foreach (DB::getQueryLog() as $query) {
                expect($query['query'])->not->toContain('"invoices"', '"journal_lines"');
            }
        } finally {
            DB::disableQueryLog();
        }
    }
    foreach (['health', 'projects', 'ratios', 'postings'] as $view) {
        actingAs($founder)->get($base.'&view='.$view)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/reports')->where('entity.id', $entity)
                ->where('data.reportView', $view)->has('data.billing.projects')->where('data.billing.postings.0.memo', 'Opening deposit'));
    }
    foreach (['&view=health&view=income', '&view=health&view[]=income'] as $suffix) {
        actingAs($founder)->get($base.$suffix)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/income-report')->where('data.reportView', 'income')->missing('data.billing'));
    }
});
