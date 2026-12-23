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
use InvalidArgumentException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\CashScenarioProjection;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CashScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_manual_assumptions_are_exact_and_day_end_only(): void
    {
        $scenario = new CashScenarioProjection('2026-06-10', '2026-06-14', self::assumptions());
        $projection = $scenario->project('100.1234');
        $this->assertSame('200.0000', $projection['inflow']);
        $this->assertSame('160.0001', $projection['outflow']);
        $this->assertSame('39.9999', $projection['net']);
        $this->assertSame('140.1233', $projection['closing']);
        $this->assertSame('-49.8767', $projection['lowestDayEnd']);
        $this->assertSame('2026-06-11', $projection['firstNegativeDay']);
        $this->assertSame([
            ['date' => '2026-06-11', 'inflow' => '0.0000', 'outflow' => '150.0001', 'closing' => '-49.8767'],
            ['date' => '2026-06-12', 'inflow' => '200.0000', 'outflow' => '10.0000', 'closing' => '140.1233'],
            ['date' => '2026-06-13', 'inflow' => '0.0000', 'outflow' => '0.0000', 'closing' => '140.1233'],
            ['date' => '2026-06-14', 'inflow' => '0.0000', 'outflow' => '0.0000', 'closing' => '140.1233'],
        ], $projection['days']);
        $this->assertSame('Synthetic expected payment', $projection['assumptions'][0]['label']);
        $this->assertSame('200.0000', $projection['assumptions'][1]['amount']);
    }

    public function test_empty_scenario_is_not_an_inferred_receipt_and_large_exact_amounts_survive(): void
    {
        $empty = new CashScenarioProjection('2026-06-10', '2026-06-11', []);
        $projection = $empty->project('-0.0001');
        $this->assertSame('-0.0001', $projection['closing']);
        $this->assertSame('0.0000', $projection['inflow']);
        $this->assertSame('0.0000', $projection['outflow']);
        $this->assertSame('2026-06-11', $projection['firstNegativeDay']);
        $large = new CashScenarioProjection('2026-06-10', '2026-06-11', [['date' => '2026-06-11', 'direction' => 'inflow', 'amount' => '9999999999999999.1111']]);
        $this->assertSame('10000000000000000.1112', $large->project('1.0001')['closing']);

        // The date loop cannot wrap after the largest accepted ISO year.
        $edge = new CashScenarioProjection('9999-12-30', '9999-12-31', []);
        $this->assertCount(1, $edge->project('0.0000')['days']);
        $this->assertSame('9999-12-31', $edge->project('0.0000')['days'][0]['date']);
    }

    /** @return array<string,array{string,array<mixed>}> */
    public static function invalidScenarios(): array
    {
        $line = ['date' => '2026-06-11', 'direction' => 'inflow', 'amount' => '1.0000'];

        return [
            'same-day horizon' => ['2026-06-10', []],
            'over 90 days' => ['2026-09-09', []],
            'invalid date' => ['2026-06-31', []],
            'too many assumptions' => ['2026-06-11', array_fill(0, 101, $line)],
            'association not list' => ['2026-06-11', ['row' => $line]],
            'same-day assumption' => ['2026-06-11', [array_replace($line, ['date' => '2026-06-10'])]],
            'beyond horizon' => ['2026-06-11', [array_replace($line, ['date' => '2026-06-12'])]],
            'unknown direction' => ['2026-06-11', [array_replace($line, ['direction' => 'transfer'])]],
            'floating JSON number' => ['2026-06-11', [array_replace($line, ['amount' => 1.01])]],
            'integer JSON number' => ['2026-06-11', [array_replace($line, ['amount' => 1])]],
            'rounded input' => ['2026-06-11', [array_replace($line, ['amount' => '1.00001'])]],
            'exponent input' => ['2026-06-11', [array_replace($line, ['amount' => '1e6'])]],
            'negative amount' => ['2026-06-11', [array_replace($line, ['amount' => '-1'])]],
            'zero amount' => ['2026-06-11', [array_replace($line, ['amount' => '0.0000'])]],
            'unrecognized currency field' => ['2026-06-11', [$line + ['currency' => 'USD']]],
        ];
    }

    /** @param array<mixed> $assumptions */
    #[DataProvider('invalidScenarios')]
    public function test_invalid_manual_inputs_are_rejected(string $through, array $assumptions): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CashScenarioProjection('2026-06-10', $through, $assumptions);
    }

    public function test_route_authorization_currency_and_current_cutoff(): void
    {
        [$owner, $org, $entity] = $this->fixture('access');
        [, $foreign, $foreignEntity] = $this->fixture('foreign');
        $url = "/work/{$org->slug}/finance/reports/cash-scenario";
        $body = self::body($entity);
        $this->actingAs(User::factory()->create())->postJson($url, $body)->assertNotFound();
        $member = User::factory()->create();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        $this->actingAs($member)->postJson($url, $body)->assertForbidden();
        $this->actingAs($owner)->postJson($url, self::body($foreignEntity))->assertNotFound();
        $this->postJson("/work/{$foreign->slug}/finance/reports/cash-scenario", self::body($foreignEntity))->assertNotFound();
        $this->postJson($url, array_replace($body, ['currency' => 'EUR']))->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->postJson($url, array_replace($body, ['as_at' => '2026-06-09']))->assertUnprocessable()->assertJsonValidationErrors('as_at');
        $invalid = $body;
        $invalid['assumptions'][0]['amount'] = 150.0001;
        $this->postJson($url, $invalid)->assertUnprocessable()->assertJsonValidationErrors('assumptions.0.amount');
        $this->getJson($url)->assertNotFound();
    }

    public function test_scenario_shell_does_not_prepare_books_or_load_legacy_billing(): void
    {
        [$owner, $org, $entity] = $this->fixture('shell');
        $before = $this->financialSnapshot($org);
        $this->withoutVite();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($owner)->get("/work/{$org->slug}/finance?section=reports&view=cash-scenario&entity={$entity}")
                ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('finance/reports')->where('data.reportView', 'cash-scenario')
                ->missing('data.billing')->missing('data.cashScenario'));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('"journal_lines"', $query['query']);
            $this->assertStringNotContainsString('cash_legs', $query['query']);
            $this->assertStringNotContainsString('"invoices"', $query['query']);
        }
        $this->assertSame($before, $this->financialSnapshot($org));
    }

    public function test_no_book_basis_never_returns_projected_amounts_or_provisions_books(): void
    {
        [$owner, $org, $entity] = $this->fixture('empty');
        $before = $this->financialSnapshot($org);
        $url = "/work/{$org->slug}/finance/reports/cash-scenario";
        $this->actingAs($owner)->postJson($url, self::body($entity))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'unavailable')
            ->assertJsonPath('reason', DB::getDriverName() === 'pgsql' ? 'no_identified_accounts' : 'requires_postgresql')
            ->assertJsonPath('recordedCommitments.state', 'not_included')
            ->assertJsonMissingPath('historical')->assertJsonMissingPath('projection');
        $this->assertSame($before, $this->financialSnapshot($org));
    }

    public function test_exact_posted_basis_not_future_journals_or_due_obligations_and_no_writes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact posted cash bridge requires PostgreSQL.');
        }

        [$owner, $org, $entity] = $this->fixture('exact');
        app(ApplyChartOfAccounts::class)->handle($org, $entity);
        $this->entry($org, $entity, '2026-06-10', '100.1234');
        $this->entry($org, $entity, '2026-06-11', '999.0000');
        $before = $this->financialSnapshot($org);
        $url = "/work/{$org->slug}/finance/reports/cash-scenario";
        $this->actingAs($owner)->postJson($url, self::body($entity))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'available')->assertJsonPath('entityId', $entity)
            ->assertJsonPath('historical.closing', '100.1234')
            ->assertJsonPath('historical.basis', 'posted_cash_books')
            ->assertJsonPath('recordedCommitments.state', 'not_included')
            ->assertJsonPath('recordedCommitments.receivables', 'separate_due_register')
            ->assertJsonPath('recordedCommitments.payables', 'no_verified_schedule')
            ->assertJsonPath('projection.closing', '140.1233')
            ->assertJsonPath('projection.firstNegativeDay', '2026-06-11')
            ->assertJsonPath('projection.lowestDayEnd', '-49.8767')
            ->assertJsonCount(4, 'projection.days');
        $this->assertSame($before, $this->financialSnapshot($org));
    }

    /** @return list<array{date:string,direction:string,amount:string,label:string}> */
    private static function assumptions(): array
    {
        return [
            ['date' => '2026-06-11', 'direction' => 'outflow', 'amount' => '150.0001', 'label' => 'Synthetic expected payment'],
            ['date' => '2026-06-12', 'direction' => 'inflow', 'amount' => '200', 'label' => 'Synthetic expected receipt'],
            ['date' => '2026-06-12', 'direction' => 'outflow', 'amount' => '10', 'label' => 'Synthetic expected expense'],
        ];
    }

    /** @return array{entity:int,currency:string,as_at:string,through:string,assumptions:list<array{date:string,direction:string,amount:string,label:string}>} */
    private static function body(int $entity): array
    {
        return ['entity' => $entity, 'currency' => 'XOF', 'as_at' => '2026-06-10', 'through' => '2026-06-14', 'assumptions' => self::assumptions()];
    }

    /** @return array{User,Organization,int} */
    private function fixture(string $suffix): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic scenario '.$suffix, 'cash-scenario-'.$suffix);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);

        return [$owner, $org, $entity->id];
    }

    /** @return list<string> */
    private function financialSnapshot(Organization $org): array
    {
        return array_map(static fn (string $table): string => DB::table($table)
            ->where('organization_id', $org->id)->orderBy('id')->get()->toJson(),
            ['ledger_accounts', 'fiscal_periods', 'journal_entries', 'journal_lines', 'bank_accounts', 'invoices', 'payments', 'allocations']);
    }

    private function entry(Organization $org, int $entity, string $date, string $amount): void
    {
        $period = FiscalPeriod::firstOrCreate([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'starts' => '2026-01-01', 'ends' => '2026-12-31',
        ], ['status' => 'open']);
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $cash = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '521')->sole()->id;
        $income = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '701')->sole()->id;
        // Synthetic read fixture only; no posting action or future production event.
        $entry = DB::table('journal_entries')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period->id,
            'reference' => 'SYN-CASH-SCENARIO-'.$date, 'transaction_date' => $date, 'journal_code' => 'BQ',
            'description' => 'Synthetic cutoff fixture', 'currency' => 'XOF', 'status' => 'posted',
            'posted_by' => $actor->id, 'posted_at' => $date.' 12:00:00',
        ]);
        DB::table('journal_lines')->insert([
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $cash, 'debit' => $amount, 'credit' => '0'],
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $income, 'debit' => '0', 'credit' => $amount],
        ]);
    }
}
