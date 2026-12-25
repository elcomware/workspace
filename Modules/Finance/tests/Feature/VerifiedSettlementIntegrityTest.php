<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\AllocatePayment;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class VerifiedSettlementIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_exact_balance_never_rounds_an_outstanding_unit_away_or_accepts_an_overpayment(): void
    {
        [$org, , $actor, $invoice] = $this->fixture('precision', '1.0001');
        $action = app(RecordInvoicePayment::class);
        $first = $action->handle($org, $actor, $invoice, ['amount' => '1.0000', 'date' => '2026-02-10', 'reference' => 'Ref-1']);
        $this->assertSame('partially_paid', $invoice->refresh()->status);
        $again = $action->handle($org, $actor, $invoice, ['amount' => '1.0000', 'date' => '2026-02-10', 'reference' => 'ref-1']);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, Allocation::query()->count());
        try {
            $action->handle($org, $actor, $invoice, ['amount' => '0.0002', 'date' => '2026-02-10', 'reference' => 'Ref-2']);
            $this->fail('Overpayment must not be tolerated');
        } catch (ValidationException) {
            $this->assertSame(1, Payment::query()->count());
        }
        $action->handle($org, $actor, $invoice, ['amount' => '0.0001', 'date' => '2026-02-10', 'reference' => 'Ref-3']);
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_verified_bank_receipt_reuses_an_existing_posted_entry_and_matches_exactly_once(): void
    {
        [$org, $owner, $actor, $invoice, $bank] = $this->fixture('verified', '100.0000');
        [$transaction, $entry] = $this->matched($org, $owner, $actor, $bank, '40.0000');
        $action = app(VerifyBankReceipt::class);
        $data = ['entity_id' => $bank->legal_entity_id, 'account_id' => $invoice->account_id, 'currency' => 'XOF', 'amount' => '40.0000', 'minor_units' => 0];
        if (DB::getDriverName() !== 'pgsql') {
            try {
                $action->handle($org, $owner, $invoice->id, $bank->id, $transaction->id, $data);
                $this->fail('Verified settlement must require fixed-precision storage');
            } catch (ValidationException) {
                $this->assertSame(0, VerifiedReceipt::query()->count());
                $this->assertSame(0, Payment::query()->count());
            }

            return;
        }
        $first = $action->handle($org, $owner, $invoice->id, $bank->id, $transaction->id, $data);
        $repeat = $action->handle($org, $owner, $invoice->id, $bank->id, $transaction->id, $data);
        $this->assertSame($first->id, $repeat->id);
        $this->assertSame($entry->id, $first->entry_id);
        $this->assertSame('40.0000', $first->amount);
        $this->assertSame('partially_paid', $invoice->refresh()->status);
        $this->assertSame(1, JournalEntry::query()->count());
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, Allocation::query()->count());
        $this->assertSame(1, VerifiedReceipt::query()->count());
        $match = BankTransactionMatch::query()->where('bank_transaction_id', $transaction->id)->sole();
        try {
            app(SetBankTransactionMatch::class)->unmatch($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $match->id);
            $this->fail('Verified evidence cannot be removed without refund review');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->refused(fn () => app(ReverseJournalEntry::class)->handle($org, $actor, $entry, $entry->period_id, '2026-02-11'));
        $this->refused(fn () => app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => '40.0000', 'date' => '2026-02-10', 'reference' => $transaction->reference]));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, JournalEntry::query()->count());
        $this->assertSame($match->id, BankTransactionMatch::query()->sole()->id);
        $otherInvoice = Invoice::create(['organization_id' => $org->id, 'legal_entity_id' => $invoice->legal_entity_id, 'account_id' => $invoice->account_id, 'reference' => 'OTHER-SYNTH', 'issued_on' => '2026-02-01', 'due_on' => '2026-03-01', 'currency' => 'XOF', 'status' => 'issued']);
        InvoiceLine::create(['organization_id' => $org->id, 'invoice_id' => $otherInvoice->id, 'description' => 'Other synthetic line', 'quantity' => '1', 'unit_price' => '100', 'tax_rate' => '0']);
        $this->refused(fn () => $action->handle($org, $owner, $otherInvoice->id, $bank->id, $transaction->id, $data));
        $this->assertSame('issued', $otherInvoice->refresh()->status);
        [$secondTransaction, $secondEntry] = $this->matched($org, $owner, $actor, $bank, '60.0000', 'SYNTH-RECEIPT-2');
        $second = $action->handle($org, $owner, $invoice->id, $bank->id, $secondTransaction->id, array_replace($data, ['amount' => '60.0000']));
        $this->assertSame($secondEntry->id, $second->entry_id);
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(2, Payment::query()->count());
        $this->assertSame(2, Allocation::query()->count());
        $this->assertSame(2, VerifiedReceipt::query()->count());
        $this->assertSame(2, JournalEntry::query()->count());
    }

    public function test_rejects_invalid_precision_and_wrong_payer_without_recording_any_payment(): void
    {
        [$org, , $actor, $invoice] = $this->fixture('invalid', '10.0000');
        foreach (['1.00001', '1e1', '-1', '0', '10000000000000000'] as $value) {
            $this->refused(fn () => app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => $value, 'date' => '2026-02-10']));
        }
        $other = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Other synthetic buyer', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $payment = Payment::create(['organization_id' => $org->id, 'account_id' => $other->id, 'reference' => 'WRONG', 'currency' => 'XOF', 'amount' => '1', 'method' => 'bank', 'paid_on' => '2026-02-10']);
        $this->refused(fn () => app(AllocatePayment::class)->handle($org, $actor, $payment, $invoice, '1'));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(0, Allocation::query()->count());
        $this->assertSame('issued', $invoice->refresh()->status);
    }

    public function test_verified_settlement_refuses_mismatch_unmatched_and_unauthorised_actor(): void
    {
        [$org, $owner, $actor, $invoice, $bank] = $this->fixture('deny', '100.0000');
        [$transaction] = $this->matched($org, $owner, $actor, $bank, '40.0000');
        $action = app(VerifyBankReceipt::class);
        $data = ['entity_id' => $bank->legal_entity_id, 'account_id' => $invoice->account_id, 'currency' => 'XOF', 'amount' => '40.0000', 'minor_units' => 0];
        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $member, $member->name, 'member', $actor);
        try {
            $action->handle($org, $member, $invoice->id, $bank->id, $transaction->id, $data);
            $this->fail('Finance permission is required');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $outer = User::factory()->create();
        try {
            $action->handle($org, $outer, $invoice->id, $bank->id, $transaction->id, $data);
            $this->fail('Tenant membership is required');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        foreach ([['amount' => '40.0001'], ['amount' => '40.01'], ['amount' => '39'], ['currency' => 'EUR'], ['account_id' => $invoice->account_id + 999]] as $bad) {
            $this->refused(fn () => $action->handle($org, $owner, $invoice->id, $bank->id, $transaction->id, array_replace($data, $bad)));
        }
        $unmatched = BankTransaction::create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-10', 'reference' => 'UNMATCHED', 'amount' => '40']);
        $this->refused(fn () => $action->handle($org, $owner, $invoice->id, $bank->id, $unmatched->id, $data));
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, Allocation::query()->count());
        $this->assertSame(0, VerifiedReceipt::query()->count());
        $this->assertSame('issued', $invoice->refresh()->status);
    }

    public function test_postgres_preserves_the_largest_exact_precision_and_rejects_verified_overpayment(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Fixed NUMERIC precision requires PostgreSQL.');
        }
        [$org, , $actor, $invoice] = $this->fixture('large', '8999999999999999.9999');
        $one = app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => '8999999999999999.9998', 'date' => '2026-02-10', 'reference' => 'BIG-1']);
        $this->assertSame('8999999999999999.9998', $one->refresh()->amount);
        $this->assertSame('partially_paid', $invoice->refresh()->status);
        app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => '0.0001', 'date' => '2026-02-10', 'reference' => 'BIG-2']);
        $this->assertSame('paid', $invoice->refresh()->status);
        [$secondOrg, $owner, $secondActor, $smallInvoice, $bank] = $this->fixture('overpay', '100.0000');
        [$transaction] = $this->matched($secondOrg, $owner, $secondActor, $bank, '101.0000');
        $data = ['entity_id' => $bank->legal_entity_id, 'account_id' => $smallInvoice->account_id, 'currency' => 'XOF', 'amount' => '101.0000', 'minor_units' => 0];
        $this->refused(fn () => app(VerifyBankReceipt::class)->handle($secondOrg, $owner, $smallInvoice->id, $bank->id, $transaction->id, $data));
        $this->assertSame(0, Payment::query()->where('organization_id', $secondOrg->id)->count());
        $this->assertSame(0, VerifiedReceipt::query()->where('organization_id', $secondOrg->id)->count());
        $this->assertSame('issued', $smallInvoice->refresh()->status);
    }

    public function test_postgres_upgrade_refuses_ambiguous_historical_receipts_without_editing_them(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Transactional migration rehearsal requires PostgreSQL.');
        }
        [$org, , , $invoice] = $this->fixture('upgrade', '100.0000');
        // Within this scratch test's transaction, simulate the old schema in reverse
        // dependency order. Later empty refund history deliberately restricts
        // dropping verified receipts in production; do not bypass those FKs or cascade.
        // RefreshDatabase rolls back both DDL and synthetic history after this test.
        $refundReturn = require __DIR__.'/../../database/migrations/2026_12_26_000250_create_manual_refund_return_evidence.php';
        $refundReturn->down();
        $refundReview = require __DIR__.'/../../database/migrations/2026_12_26_000243_create_manual_refund_reservations.php';
        $refundReview->down();
        $migration = require __DIR__.'/../../database/migrations/2026_12_25_040000_add_verified_receipts.php';
        $migration->down();
        foreach (['OLD-One' => 'AbC-123', 'OLD-Two' => ' abc-123 '] as $number => $reference) {
            Payment::create(['organization_id' => $org->id, 'account_id' => $invoice->account_id, 'reference' => $number, 'external_reference' => $reference, 'currency' => 'XOF', 'amount' => '10', 'method' => 'bank', 'paid_on' => '2026-02-10']);
        }
        $before = Payment::query()->where('organization_id', $org->id)->orderBy('id')->pluck('external_reference')->all();
        try {
            $migration->up();
            $this->fail('Ambiguous history must block the migration');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Duplicate historical payment references', $e->getMessage());
        }
        $this->assertSame($before, Payment::query()->where('organization_id', $org->id)->orderBy('id')->pluck('external_reference')->all());
        $this->assertSame(2, Payment::query()->where('organization_id', $org->id)->count());
    }

    private function refused(Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected settlement validation refusal');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return array{Organization, User, Membership, Invoice, BankAccount} */
    private function fixture(string $slug, string $amount): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic settlement', 'settlement-'.$slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);
        $contact = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Synthetic buyer', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $invoice = Invoice::create(['organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'account_id' => $contact->id, 'reference' => 'SYNTH-INV', 'issued_on' => '2026-02-01', 'due_on' => '2026-03-01', 'currency' => 'XOF', 'status' => 'issued']);
        InvoiceLine::create(['organization_id' => $org->id, 'invoice_id' => $invoice->id, 'description' => 'Synthetic line', 'quantity' => '1', 'unit_price' => $amount, 'tax_rate' => '0']);
        $ledger = LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('role', 'cash')->sole();
        $bank = BankAccount::create(['organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'ledger_account_id' => $ledger->id, 'name' => 'Synthetic bank', 'currency' => 'XOF', 'masked_number' => '0101']);

        return [$org, $owner, $actor, $invoice, $bank];
    }

    /** @return array{BankTransaction, JournalEntry} */
    private function matched(Organization $org, User $owner, Membership $actor, BankAccount $bank, string $amount, string $reference = 'SYNTH-RECEIPT'): array
    {
        $receivable = LedgerAccount::query()->ofEntity($org->id, $bank->legal_entity_id)->where('role', 'receivable')->sole();
        $entry = app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $bank->legal_entity_id, 'transaction_date' => '2026-02-10', 'journal' => 'BQ', 'description' => 'Synthetic customer receipt', 'currency' => 'XOF', 'lines' => [
            ['ledger_account_id' => $bank->ledger_account_id, 'debit' => $amount, 'credit' => '0'],
            ['ledger_account_id' => $receivable->id, 'debit' => '0', 'credit' => $amount],
        ]]);
        $transaction = BankTransaction::create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-10', 'reference' => $reference, 'amount' => $amount]);
        $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        app(SetBankTransactionMatch::class)->match($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $line->id);

        return [$transaction, $entry];
    }
}
