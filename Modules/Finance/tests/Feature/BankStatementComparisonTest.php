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
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\AuditEvent;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\BankReconciliation;
use Modules\Finance\Services\BankStatementComparison;
use Modules\Finance\Services\BankStatementComparisonUnavailable;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BankStatementComparisonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_complete_statement_equation_and_posted_book_comparison_are_exact_and_read_only(): void
    {
        $this->requirePostgres();
        [$org, $owner, $actor, $bank] = $this->fixture();
        $opening = $this->entry($org, $actor, $bank, '2026-02-01', '100.1234');
        $matched = $this->entry($org, $actor, $bank, '2026-02-04', '20.0001');
        $reversed = $this->entry($org, $actor, $bank, '2026-02-04', '-5.0100');
        $review = $this->entry($org, $actor, $bank, '2026-02-04', '2');
        $this->entry($org, $actor, $bank, '2026-02-05', '-3');
        $this->entry($org, $actor, $bank, '2026-02-06', '500');
        for ($i = 0; $i < 203; $i++) {
            $this->transaction($bank, '0.1001', '2026-02-04');
        }
        $this->transaction($bank, '-4.0001', '2026-02-05');
        $this->transaction($bank, '900', '2026-02-06');
        $this->transaction($bank, '400', '2026-02-01');
        $this->transaction($bank, '6', '2026-02-04')->update(['entry_id' => $opening->id]);
        foreach ([[$matched, '20.0001'], [$reversed, '-5.0100'], [$review, '2']] as [$entry, $amount]) {
            $transaction = $this->transaction($bank, $amount, '2026-02-04');
            $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
            app(SetBankTransactionMatch::class)->match($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $line->id);
            if ($entry->id === $review->id) {
                $transaction->update(['entry_id' => null]);
            }
        }
        app(ReverseJournalEntry::class)->handle($org, $actor, $reversed, null, '2026-02-08');
        $before = [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count(), AuditEvent::count()];
        $report = app(BankStatementComparison::class)->preview($org, $owner, $bank->legal_entity_id, $bank->id, '2026-02-04', '2026-02-05', '100.0000', '140.0000');
        $this->assertSame('XOF', $report['bank']['currency']);
        $this->assertSame([
            'opening' => '100.0000', 'closing' => '140.0000', 'inflow' => '48.3204', 'outflow' => '9.0101',
            'movement' => '39.3103', 'computedClosing' => '139.3103', 'difference' => '0.6897', 'rows' => 208,
        ], $report['statement']);
        $this->assertSame(['rows' => 204, 'movement' => '16.3202'], $report['matches']['unmatched']);
        $this->assertSame(['rows' => 1, 'movement' => '20.0001'], $report['matches']['matched']);
        $this->assertSame(['rows' => 1, 'movement' => '-5.0100'], $report['matches']['reversed']);
        $this->assertSame(['rows' => 1, 'movement' => '6.0000'], $report['matches']['legacy']);
        $this->assertSame(['rows' => 1, 'movement' => '2.0000'], $report['matches']['review']);
        $this->assertSame('available', $report['ledger']['state']);
        $this->assertSame([
            'state' => 'available', 'accountId' => $bank->ledger_account_id,
            'opening' => '100.1234', 'closing' => '114.1135', 'movement' => '13.9901',
            'openingGap' => '-0.1234', 'closingGap' => '25.8865', 'movementGap' => '25.3202', 'unmatchedLines' => 3,
        ], $report['ledger']);
        $this->assertSame($before, [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count(), AuditEvent::count()]);
    }

    public function test_reconciliation_receipt_requires_complete_matched_evidence_and_preserves_history(): void
    {
        $this->requirePostgres();
        [$org, $owner, $actor, $bank] = $this->fixture('reconciliation');
        $this->entry($org, $actor, $bank, '2026-02-01', '100.0000');
        $entry = $this->entry($org, $actor, $bank, '2026-02-04', '20.0001');
        $transaction = $this->transaction($bank, '20.0001', '2026-02-04');
        $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        $service = app(BankReconciliation::class);
        $args = [$org, $owner, $bank->legal_entity_id, $bank->id, '2026-02-04', '2026-02-04', '100.0000', '120.0001', 'Synthetic bank statement 01'];
        $pending = $service->prepare(...$args);
        $this->assertFalse($pending['eligible']);
        $this->assertNull($pending['receipt']);
        $match = app(SetBankTransactionMatch::class)->match($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $line->id);
        $ready = $service->prepare(...$args);
        $this->assertTrue($ready['eligible']);
        $this->assertIsString($ready['receipt']);
        $this->assertArrayNotHasKey('evidence', $ready['report']);
        app(SetBankTransactionMatch::class)->unmatch($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $match->id);
        app(SetBankTransactionMatch::class)->match($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $line->id);
        $this->expectStatus(409, fn () => $service->confirm(...[...$args, $ready['receipt']]));
        $this->assertDatabaseCount('bank_reconciliation_records', 0);
        $ready = $service->prepare(...$args);
        $before = [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count()];
        $saved = $service->confirm(...[...$args, $ready['receipt']]);
        $this->assertDatabaseHas('bank_reconciliation_records', ['id' => $saved['id'], 'bank_id' => $bank->id, 'closing' => '120.0001']);
        $this->assertSame($before, [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count()]);
        $this->expectStatus(409, fn () => $service->confirm(...[...$args, $ready['receipt']]));
        $this->assertDatabaseCount('bank_reconciliation_records', 1);
        $this->assertSame('overlap', $service->prepare(...$args)['reason']);
        $this->assertSame(1, AuditEvent::query()->where('action', 'bank.reconciliation_recorded')->count());
        $url = "/work/{$org->slug}/finance/bank-reconciliations";
        $payload = ['entity' => $bank->legal_entity_id, 'bank_id' => $bank->id, 'from' => '2026-02-04', 'through' => '2026-02-04', 'opening' => '100.0000', 'closing' => '120.0001', 'source_reference' => 'Synthetic bank statement 01', 'complete_statement' => true];
        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        $this->actingAs($member)->postJson($url.'/preview', $payload)->assertForbidden();
        $this->actingAs($member)->getJson($url.'?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id)->assertForbidden();
        $this->actingAs($owner)->getJson($url.'?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('0.closing', '120.0001')->assertJsonPath('0.sourceReference', 'Synthetic bank statement 01');
        $this->actingAs($member)->getJson($url.'/'.$saved['id'].'/evidence?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id)->assertForbidden();
        $evidenceUrl = $url.'/'.$saved['id'].'/evidence?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id;
        $frozen = $this->actingAs($owner)->getJson($evidenceUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('statement.opening', '100.0000')->assertJsonPath('statement.closing', '120.0001')
            ->assertJsonPath('statement.rows', 1)->assertJsonPath('ledger.closing', '120.0001')
            ->assertJsonPath('matches.matched.rows', 1)->assertJsonMissingPath('fingerprint')
            ->assertJsonMissingPath('recorded_by')->assertJsonMissingPath('ledger.accountId')->getContent();
        $this->getJson($url.'/'.$saved['id'].'/evidence?entity='.$bank->legal_entity_id.'&bank_id=9223372036854775808')->assertUnprocessable();
        $this->getJson($url.'/9223372036854775808/evidence?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id)->assertNotFound();
        $this->getJson($url.'/'.$saved['id'].'/evidence?entity='.$bank->legal_entity_id.'&bank_id='.($bank->id + 1))->assertNotFound();
        $this->entry($org, $actor, $bank, '2026-02-08', '4.0000');
        $beforeRead = [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count(), AuditEvent::count()];
        $this->assertSame($frozen, $this->getJson($evidenceUrl)->assertOk()->getContent());
        $this->assertSame($beforeRead, [BankTransaction::count(), BankTransactionMatch::count(), JournalEntry::count(), AuditEvent::count()]);
        $this->postJson($url.'/preview', array_diff_key($payload, ['complete_statement' => true]))->assertUnprocessable()->assertJsonValidationErrors('complete_statement');
        $this->postJson($url.'/preview', $payload)->assertOk()->assertJsonPath('eligible', false)->assertJsonPath('receipt', null);
        $snapshot = (array) DB::table('bank_reconciliation_records')->where('id', $saved['id'])->first();
        unset($snapshot['id']);
        foreach (range(1, 24) as $offset) {
            $date = (new \DateTimeImmutable('2026-02-04'))->modify('-'.$offset.' days')->format('Y-m-d');
            $record = $snapshot;
            $record['from'] = $date;
            $record['through'] = $date;
            $record['source_reference'] = 'Synthetic history '.$offset;
            $content = json_decode($record['evidence'], true, flags: JSON_THROW_ON_ERROR);
            $content['from'] = $date;
            $content['through'] = $date;
            $record['evidence'] = json_encode($content, JSON_THROW_ON_ERROR);
            DB::table('bank_reconciliation_records')->insert($record);
        }
        $historyUrl = $url.'/history?entity='.$bank->legal_entity_id.'&bank_id='.$bank->id;
        $this->actingAs($member)->getJson($historyUrl)->assertForbidden();
        $first = $this->actingAs($owner)->getJson($historyUrl)->assertOk()->assertJsonCount(20, 'rows')->assertJsonPath('rows.0.id', $saved['id']);
        $cursor = $first->json('olderBefore');
        $second = $this->getJson($historyUrl.'&before='.$cursor)->assertOk()->assertJsonCount(5, 'rows')->assertJsonPath('olderBefore', null);
        $this->assertCount(25, array_unique([...array_column($first->json('rows'), 'id'), ...array_column($second->json('rows'), 'id')]));
        $this->getJson($historyUrl.'&before=9223372036854775808')->assertUnprocessable();
        $this->getJson($historyUrl.'&before=9999999')->assertNotFound();
    }

    public function test_unsafe_book_scope_returns_an_explicit_reason_and_never_a_zero_ledger(): void
    {
        $this->requirePostgres();
        [$org, $owner, $actor, $bank] = $this->fixture();
        $old = $this->entry($org, $actor, $bank, '2026-01-02', '10');
        $this->entry($org, $actor, $bank, '2026-02-04', '20');
        $this->transaction($bank, '20', '2026-02-04');
        $args = [$org, $owner, $bank->legal_entity_id, $bank->id, '2026-02-04', '2026-02-04', '10', '30'];
        $service = app(BankStatementComparison::class);
        [$otherOrg, $otherOwner, $otherActor, $otherBank] = $this->fixture('other');
        $this->entry($otherOrg, $otherActor, $otherBank, '2026-02-04', '400')->update(['currency' => 'EUR']);
        $this->expectStatus(404, fn () => $service->preview($org, $owner, $bank->legal_entity_id, $otherBank->id, '2026-02-04', '2026-02-04', '0', '0'));
        $this->expectStatus(403, fn () => $service->preview($org, $otherOwner, $bank->legal_entity_id, $bank->id, '2026-02-04', '2026-02-04', '0', '0'));
        $anotherEntity = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Second book', 'legal_form' => 'SARL', 'country' => 'BJ']);
        $this->expectStatus(404, fn () => $service->preview($org, $owner, $anotherEntity->id, $bank->id, '2026-02-04', '2026-02-04', '0', '0'));

        $expense = LedgerAccount::query()->ofEntity($org->id, $bank->legal_entity_id)->where('code', '601')->sole();
        $sales = LedgerAccount::query()->ofEntity($org->id, $bank->legal_entity_id)->where('code', '701')->sole();
        $otherEntry = app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $bank->legal_entity_id, 'transaction_date' => '2026-02-04', 'journal' => 'OD',
            'description' => 'Synthetic nonbank posting', 'currency' => 'XOF',
            'lines' => [['ledger_account_id' => $expense->id, 'debit' => '1', 'credit' => '0'],
                ['ledger_account_id' => $sales->id, 'debit' => '0', 'credit' => '1']],
        ]);
        $otherEntry->update(['currency' => 'EUR']);
        $this->assertSame('available', $service->preview(...$args)['ledger']['state']);
        $old->update(['currency' => 'EUR']);
        $mixed = $service->preview(...$args);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'mixed_ledger_currency'], $mixed['ledger']);
        $this->assertSame('0.0000', $mixed['statement']['difference']);
        $page = "/work/{$org->slug}/finance?section=banking&entity={$bank->legal_entity_id}";
        $this->actingAs($owner)->get($page)->assertInertia(fn (AssertableInertia $props) => $props
            ->where('reportIssue.code', 'posted_currency_mismatch')
            ->where('data.comparisonAccounts.0.id', $bank->id)
            ->missing('data.comparisonAccounts.0.maskedNumber')->missing('data.total')->missing('data.accounts')->missing('data.transactions'));
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        $this->actingAs($reader)->get($page)->assertForbidden();

        $copy = BankAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $bank->legal_entity_id, 'ledger_account_id' => $bank->ledger_account_id,
            'name' => 'Another synthetic bank', 'currency' => 'XOF', 'masked_number' => '••02',
        ]);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'shared_ledger_mapping'], $service->preview(...$args)['ledger']);
        $copy->delete();
        $bank->update(['currency' => 'EUR']);
        $this->assertSame(['state' => 'unavailable', 'reason' => 'bank_currency_mismatch'], $service->preview(...$args)['ledger']);
    }

    public function test_the_routed_preview_requires_explicit_inputs_permission_and_never_flashes_balances(): void
    {
        $this->requirePostgres();
        [$org, $owner, $actor, $bank] = $this->fixture();
        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        $path = "/work/{$org->slug}/finance/bank-statements/comparison";
        $payload = [
            'entity' => $bank->legal_entity_id, 'bank_id' => $bank->id, 'from' => '2026-02-01', 'through' => '2026-02-04',
            'opening' => '-11.1000', 'closing' => '-11.1000',
        ];

        $this->actingAs($member)->postJson($path, $payload)->assertForbidden();
        $this->actingAs($owner)->postJson($path, $payload)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('statement.opening', '-11.1000')->assertJsonPath('statement.rows', 0)
            ->assertJsonPath('statement.difference', '0.0000')->assertJsonPath('ledger.closingGap', '-11.1000');
        $this->post($path, array_replace($payload, ['opening' => '12.34567']))->assertUnprocessable()->assertJsonValidationErrors('opening')
            ->assertSessionMissing('_old_input');
        $this->postJson($path, array_diff_key($payload, ['closing' => '']))->assertUnprocessable()->assertJsonValidationErrors('closing');
        $this->postJson($path, array_replace($payload, ['through' => '2026-02-30']))->assertUnprocessable()->assertJsonValidationErrors('through');
        $this->postJson($path, array_replace($payload, ['through' => '2099-01-01']))->assertUnprocessable()->assertJsonValidationErrors('through');
    }

    public function test_postgres_keeps_four_decimal_digits_at_decimal_twenty_four_storage_limit(): void
    {
        $this->requirePostgres();
        [$org, $owner, $actor, $bank] = $this->fixture('max-exact');
        $this->entry($org, $actor, $bank, '2026-02-04', '9999999999999999.9998');
        $this->entry($org, $actor, $bank, '2026-02-04', '0.0001');
        $this->entry($org, $actor, $bank, '2026-02-04', '-0.0002');
        foreach (['9999999999999999.9998', '0.0001', '-0.0002'] as $amount) {
            $this->transaction($bank, $amount, '2026-02-04');
        }
        $report = app(BankStatementComparison::class)->preview($org, $owner, $bank->legal_entity_id, $bank->id,
            '2026-02-04', '2026-02-04', '0.0000', '9999999999999999.9999');
        $this->assertSame('9999999999999999.9999', $report['statement']['inflow']);
        $this->assertSame('0.0002', $report['statement']['outflow']);
        $this->assertSame('9999999999999999.9997', $report['statement']['movement']);
        $this->assertSame('0.0002', $report['statement']['difference']);
        $this->assertSame('available', $report['ledger']['state']);
        $this->assertSame('9999999999999999.9997', $report['ledger']['closing']);
        $this->assertSame('0.0002', $report['ledger']['closingGap']);
    }

    public function test_sqlite_discloses_unsupported_precision_and_returns_no_comparison_even_to_a_manager(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This test verifies SQLite refusal.');
        }
        [$org, $owner, $actor, $bank] = $this->fixture('sqlite-precision');
        $this->transaction($bank, '9999999999999999.9998', '2026-02-04');
        $base = "/work/{$org->slug}/finance";
        $body = ['entity' => $bank->legal_entity_id, 'bank_id' => $bank->id, 'from' => '2026-02-04',
            'through' => '2026-02-04', 'opening' => '0', 'closing' => '9999999999999999.9999'];
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        $this->actingAs($reader)->postJson($base.'/bank-statements/comparison', $body)->assertForbidden();
        $this->actingAs($owner)->get($base.'?section=banking&entity='.$bank->legal_entity_id)
            ->assertInertia(fn (AssertableInertia $props) => $props->where('data.comparisonAvailability', 'requires_postgresql')
                ->where('data.comparisonAccounts.0.id', $bank->id)->where('data.importAccounts.0.id', $bank->id));
        $this->postJson($base.'/bank-statements/comparison', $body)->assertConflict()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'unavailable')->assertJsonPath('reason', 'requires_postgresql')
            ->assertJsonMissingPath('statement')->assertJsonMissingPath('ledger');
        $this->expectException(BankStatementComparisonUnavailable::class);
        app(BankStatementComparison::class)->preview($org, $owner, $bank->legal_entity_id, $bank->id,
            '2026-02-04', '2026-02-04', '0', '9999999999999999.9999');
    }

    private function requirePostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact statement comparison is supported only on PostgreSQL.');
        }
    }

    /** @return array{Organization, User, Membership, BankAccount} */
    private function fixture(string $suffix = 'comparison'): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic bank comparison', 'statement-'.$suffix);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);
        $ledger = LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('code', '521')->sole();

        return [$org, $owner, $actor, BankAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'ledger_account_id' => $ledger->id,
            'name' => 'Synthetic bank', 'currency' => 'XOF', 'masked_number' => '••01',
        ])];
    }

    private function entry(Organization $org, Membership $actor, BankAccount $bank, string $date, string $amount): JournalEntry
    {
        $sales = LedgerAccount::query()->ofEntity($org->id, $bank->legal_entity_id)->where('code', '701')->sole();
        $negative = str_starts_with($amount, '-');
        $amount = ltrim($amount, '-');

        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $bank->legal_entity_id, 'transaction_date' => $date, 'journal' => 'BQ',
            'description' => 'Synthetic bank posting', 'currency' => 'XOF',
            'lines' => [
                ['ledger_account_id' => $bank->ledger_account_id, 'debit' => $negative ? '0' : $amount, 'credit' => $negative ? $amount : '0'],
                ['ledger_account_id' => $sales->id, 'debit' => $negative ? $amount : '0', 'credit' => $negative ? '0' : $amount],
            ],
        ]);
    }

    private function transaction(BankAccount $bank, string $amount, string $date): BankTransaction
    {
        return BankTransaction::create([
            'organization_id' => $bank->organization_id, 'bank_id' => $bank->id, 'booked_on' => $date,
            'reference' => fake()->uuid(), 'amount' => $amount,
        ]);
    }

    private function expectStatus(int $status, \Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
}
