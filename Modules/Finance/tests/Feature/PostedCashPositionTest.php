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
use Modules\Finance\Services\PostedCashPosition;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class PostedCashPositionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_balances_include_identified_cash_only_and_do_not_net_negative_accounts(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact cash position requires PostgreSQL.');
        }

        [$owner, $org, $entity] = $this->fixture('exact');
        [, $otherOrg, $otherEntity] = $this->fixture('foreign');
        $cash = $this->account($org, $entity, '521');
        $desk = $this->account($org, $entity, '571');
        $transit = $this->account($org, $entity, '585');
        $sales = $this->account($org, $entity, '701');
        $this->entry($org, $entity, $cash, $sales, '9999999999999999.1110', '2026-06-01');
        $this->entry($org, $entity, $cash, $sales, '0.0001', '2026-06-10');
        $this->entry($org, $entity, $transit, $desk, '5.0001', '2026-06-03');
        $this->entry($org, $entity, $sales, $cash, '0.0001', '2026-06-11');
        $this->entry($org, $entity, $cash, $sales, '5.0000', '2026-06-10', status: 'draft');
        $this->entry($otherOrg, $otherEntity, $this->account($otherOrg, $otherEntity, '521'), $this->account($otherOrg, $otherEntity, '701'), '19.1234', '2026-06-10');
        LedgerAccount::query()->whereKey($desk)->update(['active' => false]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $position = app(PostedCashPosition::class)->forEntity($org->id, $entity, '2026-06-10');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame('available', $position['state']);
        $this->assertSame('XOF', $position['currency']);
        $this->assertSame('9999999999999999.1111', $position['positive']);
        $this->assertSame('-5.0001', $position['negative']);
        $this->assertSame(2, $position['accounts']);
        $this->assertCount(1, $queries);
        $this->assertMatchesRegularExpression('/^with\b/i', ltrim($queries[0]['query']));
        $this->assertSame('9999999999999999.1110', app(PostedCashPosition::class)->forEntity($org->id, $entity, '2026-06-11')['positive'] ?? null);

        $page = '/work/'.$org->slug.'/finance?section=banking&entity='.$entity;
        $this->actingAs($owner)->get($page)->assertInertia(fn (AssertableInertia $props) => $props
            ->where('data.cashPosition.positive', '9999999999999999.1111')->where('data.cashPosition.negative', '-5.0001'));
        $this->get('/work/'.$otherOrg->slug.'/finance?section=banking&entity='.$otherEntity)->assertNotFound();
        $ordinary = User::factory()->create();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        app(OrganizationProvisioning::class)->addMember($org, $ordinary, $ordinary->name, 'member', $actor);
        $this->actingAs($ordinary)->get($page)->assertForbidden();
    }

    public function test_position_refuses_ambiguous_mapping_wrong_iso_and_unsupported_driver(): void
    {
        [, $org, $entity] = $this->fixture('invalid');
        $service = app(PostedCashPosition::class);
        if (DB::getDriverName() !== 'pgsql') {
            $this->assertSame('requires_postgresql', $service->forEntity($org->id, $entity, '2026-06-10')['reason'] ?? null);

            return;
        }
        $cash = $this->account($org, $entity, '521');
        $sales = $this->account($org, $entity, '701');
        $bank = ['organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $cash,
            'currency' => 'XOF', 'masked_number' => '••01'];
        $created = BankAccount::create($bank + ['name' => 'Synthetic cash']);
        $duplicate = BankAccount::create($bank + ['name' => 'Synthetic duplicate']);
        $this->assertPositionReason($org, $entity, 'ambiguous_bank_mapping');
        $duplicate->delete();
        $created->update(['currency' => 'USD']);
        $this->assertPositionReason($org, $entity, 'bank_currency_mismatch');
        $created->update(['currency' => 'XOF', 'ledger_account_id' => $this->account($org, $entity, '585')]);
        $this->assertPositionReason($org, $entity, 'invalid_bank_mapping');
        $created->delete();
        $wallet = LedgerAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'code' => '551', 'name' => 'Synthetic wallet',
            'class' => 5, 'category' => 'asset', 'normal_side' => 'debit', 'postable' => true, 'active' => true,
        ]);
        $this->entry($org, $entity, $wallet->id, $sales, '2.0001', '2026-06-10');
        $this->assertPositionPositive($org, $entity, '0.0000');
        BankAccount::create(array_replace($bank, ['ledger_account_id' => $wallet->id, 'name' => 'Synthetic mapped wallet']));
        $this->assertPositionPositive($org, $entity, '2.0001');
        $this->entry($org, $entity, $cash, $sales, '3.0001', '2026-06-10', currency: 'USD');
        $this->assertPositionReason($org, $entity, 'mixed_ledger_currency');
    }

    private function assertPositionReason(Organization $org, int $entity, string $reason): void
    {
        $position = app(PostedCashPosition::class)->forEntity($org->id, $entity, '2026-06-10');
        $this->assertSame('unavailable', $position['state']);
        $this->assertSame($reason, $position['reason']);
        $this->assertArrayNotHasKey('positive', $position);
    }

    private function assertPositionPositive(Organization $org, int $entity, string $amount): void
    {
        $position = app(PostedCashPosition::class)->forEntity($org->id, $entity, '2026-06-10');
        $this->assertSame('available', $position['state']);
        $this->assertSame($amount, $position['positive']);
    }

    /** @return array{User, Organization, int} */
    private function fixture(string $suffix): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic cash '.$suffix, 'cash-position-'.$suffix);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);
        FiscalPeriod::firstOrCreate([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id,
            'starts' => '2026-01-01', 'ends' => '2026-12-31',
        ], ['status' => 'open']);

        return [$owner, $org, $entity->id];
    }

    private function account(Organization $org, int $entity, string $code): int
    {
        return LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', $code)->sole()->id;
    }

    private function entry(Organization $org, int $entity, int $debit, int $credit, string $amount, string $date, string $status = 'posted', string $currency = 'XOF'): void
    {
        $period = FiscalPeriod::query()->ofEntity($org->id, $entity)->where('starts', '<=', $date)->where('ends', '>=', $date)->sole();
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $entry = DB::table('journal_entries')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period->id,
            'reference' => sprintf('SYN-%s-%d-%d-%s', $date, $debit, $credit, $status), 'transaction_date' => $date,
            'journal_code' => 'BQ', 'description' => 'Synthetic position read fixture', 'currency' => $currency, 'status' => $status,
            'posted_by' => $status === 'posted' ? $actor->id : null, 'posted_at' => $status === 'posted' ? $date.' 12:00:00' : null,
        ]);
        DB::table('journal_lines')->insert([
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $debit, 'debit' => $amount, 'credit' => '0'],
            ['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $credit, 'debit' => '0', 'credit' => $amount],
        ]);
    }
}
