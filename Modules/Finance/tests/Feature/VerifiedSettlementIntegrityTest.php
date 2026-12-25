<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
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
    private function matched(Organization $org, User $owner, Membership $actor, BankAccount $bank, string $amount): array
    {
        $receivable = LedgerAccount::query()->ofEntity($org->id, $bank->legal_entity_id)->where('role', 'receivable')->sole();
        $entry = app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $bank->legal_entity_id, 'transaction_date' => '2026-02-10', 'journal' => 'BQ', 'description' => 'Synthetic customer receipt', 'currency' => 'XOF', 'lines' => [
            ['ledger_account_id' => $bank->ledger_account_id, 'debit' => $amount, 'credit' => '0'],
            ['ledger_account_id' => $receivable->id, 'debit' => '0', 'credit' => $amount],
        ]]);
        $transaction = BankTransaction::create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-10', 'reference' => 'SYNTH-RECEIPT', 'amount' => $amount]);
        $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        app(SetBankTransactionMatch::class)->match($org, $owner, $bank->legal_entity_id, $bank->id, $transaction->id, $line->id);

        return [$transaction, $entry];
    }
}
