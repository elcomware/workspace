<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class PostedCashBridgePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_shell_is_read_only_and_does_not_load_ledger_or_legacy_billing(): void
    {
        [$owner, $org, $entity] = $this->fixture('shell');
        $base = "/work/{$org->slug}/finance";
        $before = $this->financeSnapshot($org);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($owner)->get($base."?section=reports&view=cash-bridge&entity={$entity}")
                ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('finance/reports')
                ->where('data.reportView', 'cash-bridge')
                ->missing('data.billing')
                ->missing('data.cashBridge'));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('"journal_lines"', $query['query']);
            $this->assertStringNotContainsString('cash_legs', $query['query']);
            $this->assertStringNotContainsString('"invoices"', $query['query']);
        }
        $this->assertSame($before, $this->financeSnapshot($org));
    }

    public function test_report_requires_entity_and_finance_read_and_refuses_bad_dates(): void
    {
        [$owner, $org, $entity] = $this->fixture('access');
        [, $foreignOrg, $foreignEntity] = $this->fixture('foreign');
        $url = "/work/{$org->slug}/finance/reports/cash-bridge";
        $query = "?entity={$entity}&from=2026-02-01&to=2026-02-10";
        $this->actingAs(User::factory()->create())->getJson($url.$query)->assertNotFound();
        $member = User::factory()->create();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        $this->actingAs($member)->getJson($url.$query)->assertForbidden();
        $this->get("/work/{$org->slug}/finance?section=reports&view=cash-bridge&entity={$entity}")->assertForbidden();
        $this->actingAs($owner)->getJson($url.'?entity='.$foreignEntity)->assertNotFound();
        $this->getJson("/work/{$foreignOrg->slug}/finance/reports/cash-bridge?entity={$foreignEntity}")->assertNotFound();
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($url.'?entity[]=1')->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($url."?entity={$entity}&from=2026-02-30&to=2026-03-01")->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url."?entity={$entity}&from=2026-02-10&to=2026-02-01")->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url."?entity={$entity}&to=2026-06-11")->assertUnprocessable()->assertJsonValidationErrors('to');

        $before = $this->financeSnapshot($org);
        $reply = $this->getJson($url.$query)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('entityId', $entity)->assertJsonPath('from', '2026-02-01')->assertJsonPath('through', '2026-02-10')
            ->assertJsonPath('state', 'unavailable');
        $reply->assertJsonMissingPath('opening')->assertJsonMissingPath('closing')->assertJsonMissingPath('period');
        $this->assertSame($before, $this->financeSnapshot($org));
    }

    public function test_exact_opening_closing_and_categories_and_failed_scope_do_not_expose_amounts(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact cash bridge requires PostgreSQL.');
        }
        [$owner, $org, $entity] = $this->fixture('exact');
        app(ApplyChartOfAccounts::class)->handle($org, $entity);
        $period = FiscalPeriod::firstOrCreate([
            'organization_id' => $org->id, 'legal_entity_id' => $entity,
            'starts' => '2026-01-01', 'ends' => '2026-12-31',
        ], ['status' => 'open']);
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $cash = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '521')->sole()->id;
        $petty = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '571')->sole()->id;
        $sales = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '701')->sole()->id;
        $records = [
            ['2026-01-31', $cash, $sales, '100.1234'],
            ['2026-02-01', $cash, $sales, '10.0011'],
            ['2026-02-02', $petty, $cash, '7.0000'],
        ];
        foreach ($records as $index => [$date, $dr, $cr, $amount]) {
            $entry = DB::table('journal_entries')->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period->id,
                'reference' => 'SYN-BRIDGE-HTTP-'.$index, 'transaction_date' => $date,
                'journal_code' => 'BQ', 'description' => 'Synthetic cash bridge page fixture', 'currency' => 'XOF',
                'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => $date.' 12:00:00',
            ]);
            DB::table('journal_lines')->insert([
                ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $dr, 'debit' => $amount, 'credit' => '0'],
                ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $cr, 'debit' => '0', 'credit' => $amount],
            ]);
        }

        $url = "/work/{$org->slug}/finance/reports/cash-bridge?entity={$entity}&from=2026-02-01&to=2026-02-10";
        $before = $this->financeSnapshot($org);
        $this->actingAs($owner)->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'available')
            ->assertJsonPath('entityId', $entity)->assertJsonPath('currency', 'XOF')
            ->assertJsonPath('opening', '100.1234')->assertJsonPath('closing', '110.1245')
            ->assertJsonPath('period.inflow', '17.0011')->assertJsonPath('period.outflow', '7.0000')->assertJsonPath('period.net', '10.0011')
            ->assertJsonPath('internal.inflow', '7.0000')->assertJsonPath('internal.net', '0.0000')
            ->assertJsonPath('unclassified.net', '10.0011')->assertJsonPath('unclassified.entries', 1)
            ->assertJsonPath('difference', '0.0000');
        $this->assertSame($before, $this->financeSnapshot($org));

        BankAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $cash,
            'name' => 'Synthetic mismatched bank', 'currency' => 'EUR', 'masked_number' => '••10',
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('state', 'unavailable')
            ->assertJsonPath('reason', 'bank_currency_mismatch')
            ->assertJsonMissingPath('opening')->assertJsonMissingPath('closing')->assertJsonMissingPath('period')->assertJsonMissingPath('internal');
    }

    /** @return array{User, Organization, int} */
    private function fixture(string $suffix): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic bridge '.$suffix, 'cash-bridge-page-'.$suffix);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);

        return [$owner, $org, $entity->id];
    }

    /** @return list<string> */
    private function financeSnapshot(Organization $org): array
    {
        return array_map(static fn (string $table): string => DB::table($table)
            ->where('organization_id', $org->id)->orderBy('id')->get()->toJson(),
            ['ledger_accounts', 'fiscal_periods', 'journal_entries', 'journal_lines', 'bank_accounts']);
    }
}
