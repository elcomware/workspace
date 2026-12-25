<?php

namespace Tests\Support\Commerce;

use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;

/** Actual synthetic outgoing statement and matched compensating ledger. */
trait ManualRefundReturnFixture
{
    use ManualRefundFixture;

    /** @return array{BankAccount,BankTransaction,JournalEntry,BankTransactionMatch} */
    private function matchedReturn(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, string $amount, string $reference): array
    {
        $bank = BankAccount::query()->ofEntity($org->id, $order->sellerId)->sole();
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $entry = app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $order->sellerId, 'transaction_date' => '2026-06-10', 'journal' => 'BQ', 'description' => 'Synthetic independently recorded outgoing return', 'currency' => $order->currency,
            'lines' => [['ledger_account_id' => $receivable->id, 'debit' => $amount, 'credit' => '0'], ['ledger_account_id' => $bank->ledger_account_id, 'debit' => '0', 'credit' => $amount]]]);
        $transaction = BankTransaction::query()->create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-06-10', 'reference' => $reference, 'amount' => '-'.$amount]);
        $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        $match = app(SetBankTransactionMatch::class)->match($org, $actor->user, $order->sellerId, $bank->id, $transaction->id, $line->id);

        return [$bank, $transaction, $entry, $match];
    }
}
