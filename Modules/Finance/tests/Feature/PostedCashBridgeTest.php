<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\PostedCashBridge;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class PostedCashBridgeTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_exact_opening_and_closing_and_gross_period_categories_in_one_snapshot(): void
    {
        [$org, $entity] = $this->fixture('exact');
        $service = app(PostedCashBridge::class);
        if (DB::getDriverName() !== 'pgsql') {
            $this->assertSame(['state' => 'unavailable', 'entityId' => $entity, 'from' => '2026-02-01', 'through' => '2026-02-10', 'reason' => 'requires_postgresql'], $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10'));

            return;
        }

        $cash = $this->account($org, $entity, '521');
        $petty = $this->account($org, $entity, '571');
        $sales = $this->account($org, $entity, '701');
        $expense = $this->account($org, $entity, '601');

        $this->entry($org, $entity, '2026-01-31', [[$cash, '100', '0'], [$sales, '0', '100']]);
        $this->entry($org, $entity, '2026-02-01', [[$cash, '25.1234', '0'], [$sales, '0', '25.1234']]);
        $this->entry($org, $entity, '2026-02-02', [[$expense, '9.25', '0'], [$cash, '0', '9.25']]);
        $this->entry($org, $entity, '2026-02-03', [[$petty, '7', '0'], [$cash, '0', '7']]);
        $this->entry($org, $entity, '2026-02-04', [[$cash, '12', '0'], [$petty, '0', '10'], [$sales, '0', '2']]);
        $this->entry($org, $entity, '2026-02-10', [[$expense, '1.005', '0'], [$cash, '0', '1.005']]);
        $this->entry($org, $entity, '2026-02-11', [[$cash, '1.005', '0'], [$expense, '0', '1.005']]);
        $this->entry($org, $entity, '2026-02-06', [[$cash, '400', '0'], [$sales, '0', '400']], status: 'draft');
        LedgerAccount::query()->whereKey($petty)->update(['active' => false]);

        [$foreignOrg, $foreignEntity] = $this->fixture('foreign');
        $this->entry($foreignOrg, $foreignEntity, '2026-02-05', [
            [$this->account($foreignOrg, $foreignEntity, '521'), '50', '0'],
            [$this->account($foreignOrg, $foreignEntity, '701'), '0', '50'],
        ], currency: 'EUR');

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $bridge = $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertCount(1, $queries);
        $this->assertMatchesRegularExpression('/^with\b/i', ltrim($queries[0]['query']));
        $this->assertSame('available', $bridge['state']);
        $this->assertSame('XOF', $bridge['currency']);
        $this->assertSame(2, $bridge['accounts']);
        $this->assertSame('100.0000', $bridge['opening']);
        $this->assertSame('116.8684', $bridge['closing']);
        $this->assertSame(['inflow' => '44.1234', 'outflow' => '27.2550', 'net' => '16.8684', 'entries' => 5], $bridge['period']);
        $this->assertSame(['inflow' => '7.0000', 'outflow' => '7.0000', 'net' => '0.0000', 'entries' => 1], $bridge['internal']);
        $this->assertSame(['inflow' => '37.1234', 'outflow' => '20.2550', 'net' => '16.8684', 'entries' => 4], $bridge['unclassified']);
        $this->assertSame('0.0000', $bridge['difference']);

        $later = $service->forEntity($org->id, $entity, '2026-02-11', '2026-02-11');
        $this->assertSame('available', $later['state']);
        $this->assertSame('116.8684', $later['opening']);
        $this->assertSame('117.8734', $later['closing']);
    }

    public function test_refuses_mapping_currency_and_entry_defects_without_amounts(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact cash bridge requires PostgreSQL.');
        }

        [$org, $entity] = $this->fixture('defects');
        $cash = $this->account($org, $entity, '521');
        $sales = $this->account($org, $entity, '701');
        $transfer = $this->account($org, $entity, '585');
        $bank = ['organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $cash,
            'currency' => 'XOF', 'masked_number' => '••01'];
        $created = BankAccount::create($bank + ['name' => 'Synthetic cash']);
        $duplicate = BankAccount::create($bank + ['name' => 'Synthetic duplicate']);
        $this->assertReason($org, $entity, 'ambiguous_bank_mapping');
        $duplicate->delete();
        $created->update(['currency' => 'USD']);
        $this->assertReason($org, $entity, 'bank_currency_mismatch');
        $created->update(['currency' => 'XOF', 'ledger_account_id' => $transfer]);
        $this->assertReason($org, $entity, 'invalid_bank_mapping');
        $created->delete();

        // Current chart admits exactly one explicit untyped wallet mapping, not a class-five guess.
        $wallet = LedgerAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'code' => '551',
            'name' => 'Synthetic wallet', 'category' => 'asset', 'normal_side' => 'debit',
            'class' => 5, 'postable' => true, 'active' => true,
        ]);
        $this->entry($org, $entity, '2026-01-31', [[$wallet->id, '2.0001', '0'], [$sales, '0', '2.0001']]);
        $read = fn (): array => app(PostedCashBridge::class)->forEntity($org->id, $entity, '2026-02-01', '2026-02-10');
        $beforeMapping = $read();
        $this->assertSame('available', $beforeMapping['state']);
        $this->assertSame('0.0000', $beforeMapping['opening']);
        BankAccount::create(array_replace($bank, ['ledger_account_id' => $wallet->id, 'name' => 'Synthetic wallet']));
        $afterMapping = $read();
        $this->assertSame('available', $afterMapping['state']);
        $this->assertSame('2.0001', $afterMapping['opening']);

        // FX after the through date cannot invalidate the earlier bridge.
        $this->entry($org, $entity, '2026-02-11', [[$cash, '8', '0'], [$sales, '0', '8']], currency: 'EUR');
        $this->assertSame('available', $read()['state']);
        $this->entry($org, $entity, '2026-01-31', [[$cash, '4', '0'], [$sales, '0', '4']], currency: 'USD');
        $this->assertReason($org, $entity, 'mixed_ledger_currency');

        [$malformedOrg, $malformedEntity] = $this->fixture('malformed');
        // Synthetic storage corruption only; never invoked via the real posting action.
        $this->entry($malformedOrg, $malformedEntity, '2026-01-31', [
            [$this->account($malformedOrg, $malformedEntity, '521'), '10', '0'],
            [$this->account($malformedOrg, $malformedEntity, '701'), '0', '9'],
        ]);
        $this->assertReason($malformedOrg, $malformedEntity, 'malformed_posted_entry');
    }

    public function test_zero_is_valid_only_for_identified_accounts_and_amounts_do_not_overflow(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact cash bridge requires PostgreSQL.');
        }
        [$org, $entity] = $this->fixture('precision');
        $service = app(PostedCashBridge::class);
        $this->assertSame('0.0000', $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10')['closing'] ?? null);
        $cash = $this->account($org, $entity, '521');
        $sales = $this->account($org, $entity, '701');
        $this->entry($org, $entity, '2026-01-31', [[$sales, '9999999999999999.1110', '0'], [$cash, '0', '9999999999999999.1110']]);
        $this->entry($org, $entity, '2026-02-10', [[$sales, '1.0001', '0'], [$cash, '0', '1.0001']]);
        $bridge = $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10');
        $this->assertSame('available', $bridge['state']);
        $this->assertSame('-9999999999999999.1110', $bridge['opening']);
        $this->assertSame('-10000000000000000.1111', $bridge['closing']);
        $this->assertSame('0.0000', $bridge['difference']);
        LedgerAccount::query()->ofEntity($org->id, $entity)->whereIn('role', ['cash', 'petty_cash'])->update(['role' => null]);
        $this->assertReason($org, $entity, 'no_identified_accounts');
    }

    public function test_cross_entity_cash_line_never_disappears_from_the_bridge(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact cash bridge requires PostgreSQL.');
        }
        [$org, $entity] = $this->fixture('cross-entity');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $other = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Other entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $other->id);
        FiscalPeriod::firstOrCreate([
            'organization_id' => $org->id, 'legal_entity_id' => $other->id,
            'starts' => '2026-01-01', 'ends' => '2026-12-31',
        ], ['status' => 'open']);
        // Other entity's valid posting is not part of this entity's amounts.
        $this->entry($org, $other->id, '2026-01-30', [
            [$this->account($org, $other->id, '521'), '31', '0'],
            [$this->account($org, $other->id, '701'), '0', '31'],
        ]);
        $service = app(PostedCashBridge::class);
        $this->assertSame('0.0000', $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10')['closing'] ?? null);

        // Synthetic storage corruption: a line belongs to the other's journal, but our current cash account.
        $this->entry($org, $other->id, '2026-01-31', [
            [$this->account($org, $entity, '521'), '17', '0'],
            [$this->account($org, $other->id, '701'), '0', '17'],
        ]);
        $this->assertReason($org, $entity, 'malformed_posted_entry');
    }

    public function test_foreign_entity_is_refused_even_on_unsupported_driver(): void
    {
        [$org] = $this->fixture('scope');
        [, $foreignEntity] = $this->fixture('not-scope');
        $this->expectException(NotFoundHttpException::class);
        app(PostedCashBridge::class)->forEntity($org->id, $foreignEntity, '2026-02-01', '2026-02-10');
    }

    public function test_invalid_ledger_range_is_rejected(): void
    {
        [$org, $entity] = $this->fixture('range');
        $this->expectException(InvalidLedgerRange::class);
        app(PostedCashBridge::class)->forEntity($org->id, $entity, '2026-02-30', '2026-03-01');
    }

    private function assertReason(Organization $org, int $entity, string $reason): void
    {
        $bridge = app(PostedCashBridge::class)->forEntity($org->id, $entity, '2026-02-01', '2026-02-10');
        $this->assertSame('unavailable', $bridge['state']);
        $this->assertSame($reason, $bridge['reason']);
        foreach (['opening', 'closing', 'period', 'internal', 'unclassified', 'difference'] as $key) {
            $this->assertArrayNotHasKey($key, $bridge);
        }
    }

    /** @return array{Organization, int} */
    private function fixture(string $suffix): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic cash bridge', 'cash-bridge-'.$suffix);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);
        FiscalPeriod::firstOrCreate([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id,
            'starts' => '2026-01-01', 'ends' => '2026-12-31',
        ], ['status' => 'open']);

        return [$org, $entity->id];
    }

    private function account(Organization $org, int $entity, string $code): int
    {
        return LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', $code)->sole()->id;
    }

    /** @param list<array{int, string, string}> $lines */
    private function entry(Organization $org, int $entity, string $date, array $lines, string $status = 'posted', string $currency = 'XOF'): void
    {
        $period = FiscalPeriod::query()->ofEntity($org->id, $entity)->where('starts', '<=', $date)->where('ends', '>=', $date)->sole();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $entry = DB::table('journal_entries')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period->id,
            'reference' => 'SYN-BRIDGE-'.(++$this->sequence), 'transaction_date' => $date,
            'journal_code' => 'BQ', 'description' => 'Synthetic cash bridge read fixture', 'currency' => $currency, 'status' => $status,
            'posted_by' => $status === 'posted' ? $actor->id : null, 'posted_at' => $status === 'posted' ? $date.' 12:00:00' : null,
        ]);
        DB::table('journal_lines')->insert(array_map(static fn (array $line): array => [
            'organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $line[0], 'debit' => $line[1], 'credit' => $line[2],
        ], $lines));
    }
}
