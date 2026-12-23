<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AssetsData;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AssetsRegisterBudgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    /** @return array<string, array{int}> */
    public static function sizes(): array
    {
        return ['25 records' => [25], '500 records' => [500], '10,000 records' => [10000]];
    }

    #[DataProvider('sizes')]
    public function test_bounded_entity_page_and_exact_totals(int $size): void
    {
        [, $org, $entity] = $this->fixture('active');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $other = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Other entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        [, $foreign, $foreignEntity] = $this->fixture('foreign');
        $ids = $this->assets($org, $entity, $size, 'A');
        $secondaryIds = $this->assets($org, $other->id, 1, 'B');
        $foreignIds = $this->assets($foreign, $foreignEntity, 1, 'Y');
        DB::table('fixed_assets')->where('id', $ids[$size - 1])->update(['name' => 'Rare literal 100% asset']);
        $this->depreciation($org, $entity, $ids[0], '0.0101', 'head');
        $this->depreciation($org, $entity, $ids[$size - 1], '0.0202', 'tail');
        $this->depreciation($org, $other->id, $secondaryIds[0], '2.0000', 'other');
        $this->depreciation($foreign, $foreignEntity, $foreignIds[0], '3.0000', 'foreign');

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $page = $this->read($org, $entity, ['page' => 2, 'per_page' => 5]);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertLessThanOrEqual(DB::getDriverName() === 'pgsql' ? 1 : 4, count($queries));
        $this->assertSame('available', $page['state']);
        $this->assertSame(array_slice($ids, 5, 5), array_column($page['assets'], 'id'));
        $this->assertSame(['total' => $size, 'page' => 2, 'perPage' => 5, 'sort' => ['key' => 'acquired', 'dir' => 'asc'], 'search' => ''], $page['serverState']);
        $this->assertSame(bcmul((string) $size, '10.0001', 4), $page['cost']);
        $this->assertSame('0.0303', $page['depreciated']);
        $this->assertSame(bcsub($page['cost'], '0.0303', 4), $page['net']);

        $last = $this->read($org, $entity, ['page' => PHP_INT_MAX, 'per_page' => 5]);
        $this->assertSame(array_slice($ids, -5), array_column($last['assets'], 'id'));
        $this->assertSame(intdiv($size, 5), $last['serverState']['page']);
        $search = $this->read($org, $entity, ['page' => 9000, 'per_page' => 5, 'search' => 'RARE literal 100%']);
        $this->assertSame([$ids[$size - 1]], array_column($search['assets'], 'id'));
        $this->assertSame('0.0202', $search['assets'][0]['depreciated']);
        $this->assertSame(1, $search['serverState']['total']);
        $this->assertSame(1, $search['serverState']['page']);
        $this->assertSame($page['cost'], $search['cost']);
        $empty = $this->read($org, $entity, ['search' => 'Rare literal 100_']);
        $this->assertSame([], $empty['assets']);
        $this->assertSame(0, $empty['serverState']['total']);
        $this->assertSame($page['cost'], $empty['cost']);
        $unsafe = $this->read($org, $entity, ['page' => 1, 'per_page' => 900, 'sort' => 'cost; DROP TABLE fixed_assets', 'dir' => 'invalid']);
        $this->assertSame(min(50, $size), count($unsafe['assets']));
        $this->assertSame(50, $unsafe['serverState']['perPage']);
        $this->assertSame(['key' => 'acquired', 'dir' => 'asc'], $unsafe['serverState']['sort']);
        $this->assertSame($secondaryIds, array_column($this->read($org, $other->id)['assets'], 'id'));
    }

    public function test_numeric_precision_and_inconsistent_currency_fail_closed(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact PostgreSQL NUMERIC fixture.');
        }
        [, $org, $entity] = $this->fixture('precision');
        $ids = $this->assets($org, $entity, 2, 'A');
        DB::table('fixed_assets')->where('id', $ids[0])->update(['cost' => '9999999999999999.1111']);
        $this->depreciation($org, $entity, $ids[0], '0.0001', 'precision');
        $report = $this->read($org, $entity);
        $this->assertSame('10000000000000009.1112', $report['cost']);
        $this->assertSame('0.0001', $report['depreciated']);
        $this->assertSame('10000000000000009.1111', $report['net']);
        DB::table('fixed_assets')->where('id', $ids[1])->update(['currency' => 'EUR']);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'inconsistent_scope'], $this->read($org, $entity));
    }

    public function test_unposted_and_mismatched_linked_depreciation_is_not_counted(): void
    {
        [, $org, $entity] = $this->fixture('linked-integrity');
        $id = $this->assets($org, $entity, 1, 'A')[0];
        $this->depreciation($org, $entity, $id, '1.0000', 'integrity');
        $entry = DB::table('journal_entries')->where('organization_id', $org->id)->where('reference', 'SYN-ASSET-integrity')->sole();
        $link = DB::table('depreciation_entries')->where('asset_id', $id);
        $this->assertSame('1.0000', $this->read($org, $entity)['depreciated']);
        DB::table('journal_entries')->where('id', $entry->id)->update(['status' => 'void']);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'inconsistent_scope'], $this->read($org, $entity));
        DB::table('journal_entries')->where('id', $entry->id)->update(['status' => 'posted']);
        $otherPeriod = FiscalPeriod::create(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'starts' => '2027-01-01', 'ends' => '2027-12-31', 'status' => 'open']);
        $link->update(['period_id' => $otherPeriod->id]);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'inconsistent_scope'], $this->read($org, $entity));
    }

    public function test_route_pagination_and_permission_and_no_asset_mutation(): void
    {
        [$owner, $org, $entity] = $this->fixture('page');
        [, , $foreignEntity] = $this->fixture('foreign-http');
        $ids = $this->assets($org, $entity, 25, 'A');
        $before = DB::table('fixed_assets')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        $url = "/work/{$org->slug}/finance?section=assets&entity={$entity}&page=2&per_page=5";
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $member = User::factory()->create();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->actingAs($owner)->get("/work/{$org->slug}/finance?section=assets&entity={$foreignEntity}")->assertNotFound();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('finance/books')->where('data.state', 'available')
            ->has('data.assets', 5)->where('data.assets.0.id', $ids[5])
            ->where('data.serverState.page', 2)->where('data.serverState.total', 25)
            ->where('data.cost', '250.0025'));
        $this->assertSame($before, DB::table('fixed_assets')->where('organization_id', $org->id)->orderBy('id')->get()->toJson());
    }

    /**
     * @param  array<string,mixed>  $query
     * @return array<string,mixed>
     */
    private function read(Organization $org, int $entity, array $query = []): array
    {
        return app(AssetsData::class)->forEntity($org->id, $entity, Request::create('/', 'GET', $query), 'XOF');
    }

    /** @return array{User, Organization, int} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic assets '.$slug, 'asset-budget-'.$slug);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);

        return [$owner, $org, $entity->id];
    }

    /** @return list<int> */
    private function assets(Organization $org, int $entity, int $count, string $prefix): array
    {
        for ($offset = 0; $offset < $count; $offset += 100) {
            $batch = [];
            for ($i = $offset; $i < min($count, $offset + 100); $i++) {
                $batch[] = [
                    'organization_id' => $org->id, 'legal_entity_id' => $entity, 'tag' => $prefix.'-'.$i,
                    'name' => 'Synthetic asset '.$i, 'cost' => '10.0001', 'currency' => 'XOF',
                    'acquired_on' => '2026-01-02', 'useful_months' => 3,
                ];
            }
            DB::table('fixed_assets')->insert($batch);
        }

        return array_values(DB::table('fixed_assets')->where('organization_id', $org->id)->where('legal_entity_id', $entity)
            ->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
    }

    private function depreciation(Organization $org, int $entity, int $asset, string $amount, string $reference): void
    {
        app(ApplyChartOfAccounts::class)->handle($org, $entity);
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $period = FiscalPeriod::query()->where('organization_id', $org->id)->where('legal_entity_id', $entity)->whereDate('starts', '2026-01-01')->whereDate('ends', '2026-12-31')->first() ?? FiscalPeriod::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity,
            'starts' => '2026-01-01', 'ends' => '2026-12-31',
            'status' => 'open',
        ]);
        $expense = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '601')->sole()->id;
        $account = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '701')->sole()->id;
        // Synthetic stored link only; exercise neither real posting nor depreciation actions.
        $entry = DB::table('journal_entries')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period->id,
            'reference' => 'SYN-ASSET-'.$reference, 'transaction_date' => '2026-01-02',
            'journal_code' => 'OD', 'description' => 'Synthetic linked asset record', 'currency' => 'XOF',
            'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => '2026-01-02 12:00:00',
        ]);
        DB::table('journal_lines')->insert([
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $expense, 'debit' => $amount, 'credit' => '0'],
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $account, 'debit' => '0', 'credit' => $amount],
        ]);
        DB::table('depreciation_entries')->insert([
            'organization_id' => $org->id, 'asset_id' => $asset, 'period_id' => $period->id, 'entry_id' => $entry, 'amount' => $amount,
        ]);
    }
}
