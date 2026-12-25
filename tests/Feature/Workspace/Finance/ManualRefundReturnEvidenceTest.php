<?php

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderRefundAdjustment;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\OrderRefundNetSettlement;
use Modules\Finance\Services\OrderRefundReservations;
use Modules\Finance\Services\OrderRefundReturns;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Commerce\ManualRefundReturnFixture;
use Tests\TestCase;

final class ManualRefundReturnEvidenceTest extends TestCase
{
    use ManualRefundReturnFixture, RefreshDatabase;

    public function test_exact_actual_outgoing_bank_and_compensating_journal_require_separate_review_and_preserve_original_receipt(): void
    {
        [$org, $actor, $reviewer, $order, $invoice, $case, $receipt] = $this->refundFixture('manual-return-proof');
        $reservations = app(OrderRefundReservations::class);
        $reservation = $reservations->submit($org, $actor, $case->id, $receipt->id, '200', '600', $reviewer->id, (string) Str::uuid());
        $reservations->decide($org, $reviewer, $reservation->id, $reservation->binding, 'approved');
        $returns = app(OrderRefundReturns::class);
        $net = app(OrderRefundNetSettlement::class);
        expect($net->find($org->id, $order->orderId)?->verifiedReturned)->toBe('0.0000');
        $this->assertDatabaseCount('order_refund_adjustments', 0);
        $bank = BankAccount::query()->ofEntity($org->id, $order->sellerId)->sole();
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $entry = app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $order->sellerId, 'transaction_date' => '2026-06-10', 'journal' => 'BQ', 'description' => 'Synthetic confirmed outgoing return', 'currency' => $order->currency,
            'lines' => [['ledger_account_id' => $receivable->id, 'debit' => '200', 'credit' => '0'], ['ledger_account_id' => $bank->ledger_account_id, 'debit' => '0', 'credit' => '200']]]);
        $transaction = BankTransaction::query()->create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-06-10', 'reference' => 'SYNTHETIC-RETURN-200', 'amount' => '-200']);
        $line = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        $match = app(SetBankTransactionMatch::class)->match($org, $actor->user, $order->sellerId, $bank->id, $transaction->id, $line->id);
        $id = (string) Str::uuid();
        expect(fn () => $returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic independent return reference', $id))->toThrow(ValidationException::class); // Disabled by default.
        config(['finance-refund-review.return_enabled' => true]);
        $request = $returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic independent return reference', $id);
        expect($returns->submit($org, $actor, $reservation->id, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payee', 'Synthetic independent return reference', $id)->id)->toBe($request->id);
        expect($net->find($org->id, $order->orderId)?->verifiedReturned)->toBe('0.0000');
        expect($returns->review($org, $reviewer, $request->id)['sourceStillMatches'])->toBeTrue();
        $decision = $returns->decide($org, $reviewer, $request->id, $request->binding, 'approved');
        expect($returns->decide($org, $reviewer, $request->id, $request->binding, 'approved')->id)->toBe($decision->id);
        $snapshot = $net->find($org->id, $order->orderId);
        $this->assertNotNull($snapshot);
        expect($snapshot->grossReceived)->toBe('600.0000')->and($snapshot->verifiedReturned)->toBe('200.0000')->and($snapshot->netReceived)->toBe('400.0000')->and($snapshot->sources)->toBe([['receiptId' => $receipt->id, 'gross' => '600.0000', 'returned' => '200.0000', 'net' => '400.0000']]);
        $book = app(BillingBook::class);
        $postings = collect($book->postings($org->id, $order->sellerId, true, $book->invoices($org->id, $order->sellerId)));
        expect((float) $postings->where('debit', 'cash')->sum('amount'))->toBe(600.0)->and((float) $postings->where('credit', 'cash')->sum('amount'))->toBe(200.0);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        expect($invoice->refresh()->status)->toBe('partially_paid');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull()->and(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('allocations', 1);
        $this->assertDatabaseCount('journal_entries', 3);
        $this->assertDatabaseCount('order_refund_adjustments', 1);
        expect(fn () => app(SetBankTransactionMatch::class)->unmatch($org, $actor->user, $order->sellerId, $bank->id, $transaction->id, $match->id))->toThrow(HttpException::class);
        expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $order->sellerId, 'transaction_date' => '2026-06-10', 'journal' => 'BQ', 'description' => 'Synthetic prohibited reversal', 'currency' => $order->currency, 'reversal_of_id' => $entry->id, 'lines' => [['ledger_account_id' => $receivable->id, 'debit' => '0', 'credit' => '200'], ['ledger_account_id' => $bank->ledger_account_id, 'debit' => '200', 'credit' => '0']]]))->toThrow(ValidationException::class);
        $adjustment = DB::table('order_refund_adjustments')->sole();
        DB::table('order_refund_adjustments')->where('id', $adjustment->id)->delete();
        expect($net->find($org->id, $order->orderId))->toBeNull()->and(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        DB::table('order_refund_adjustments')->insert((array) $adjustment);
        DB::table('journal_lines')->where('entry_id', $entry->id)->where('ledger_account_id', $bank->ledger_account_id)->update(['credit' => '199']);
        expect(fn () => $returns->decide($org, $reviewer, $request->id, $request->binding, 'approved'))->toThrow(ValidationException::class);
        expect($net->find($org->id, $order->orderId))->toBeNull()->and(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('journal_entries', 3);
    }

    public function test_full_source_return_requires_exact_independent_source_and_declined_review_does_not_release_money_or_hold(): void
    {
        [$org, $actor, $reviewer, $order, , $case, $receipt] = $this->refundFixture('manual-full-source-return');
        config(['finance-refund-review.return_enabled' => true]);
        $reservations = app(OrderRefundReservations::class);
        $reservation = $reservations->submit($org, $actor, $case->id, $receipt->id, '600', '600', $reviewer->id, (string) Str::uuid());
        $returns = app(OrderRefundReturns::class);
        [$bank, $transaction, $entry] = $this->matchedReturn($org, $actor, $order, '600', 'SYNTHETIC-RETURN-600');
        $submit = fn (int $id, int $reviewerId, ?string $requestId = null) => $returns->submit($org, $actor, $reservation->id, $bank->id, $id, $reviewerId, 'Synthetic payee', 'Synthetic return association', $requestId ?? (string) Str::uuid());
        expect(fn () => $submit($transaction->id, $reviewer->id))->toThrow(ValidationException::class); // Unapproved reservation.
        $reservations->decide($org, $reviewer, $reservation->id, $reservation->binding, 'approved');
        expect(fn () => $submit($transaction->id, $actor->id))->toThrow(ValidationException::class);
        expect(fn () => $submit($receipt->bank_transaction_id, $reviewer->id))->toThrow(ValidationException::class);
        [, $wrongAmount] = $this->matchedReturn($org, $actor, $order, '599', 'SYNTHETIC-WRONG-AMOUNT');
        expect(fn () => $submit($wrongAmount->id, $reviewer->id))->toThrow(ValidationException::class);
        [, $reviewerBooked] = $this->matchedReturn($org, $reviewer, $order, '600', 'SYNTHETIC-REVIEWER-BOOKED');
        expect(fn () => $submit($reviewerBooked->id, $reviewer->id))->toThrow(ValidationException::class); // Reviewer cannot verify own booking/match.
        $review = $submit($transaction->id, $reviewer->id);
        expect(fn () => $submit($transaction->id, $reviewer->id))->toThrow(ValidationException::class); // Same source pending.
        expect(fn () => $returns->review($org, $actor, $review->id))->toThrow(HttpException::class);
        $read = $returns->review($org, $reviewer, $review->id);
        expect($read['payee'])->toBe('Synthetic payee')->and($read['sourceReference'])->toBe('SYNTHETIC-RETURN-600');
        $this->assertNotSame('Synthetic payee', $review->getRawOriginal('payee'));
        $this->assertArrayNotHasKey('payee', $review->toArray());
        $this->assertArrayNotHasKey('evidence', $review->toArray());
        DB::table('journal_lines')->where('entry_id', $entry->id)->where('ledger_account_id', $bank->ledger_account_id)->update(['credit' => '599']);
        expect($returns->review($org, $reviewer, $review->id)['sourceStillMatches'])->toBeFalse();
        expect(fn () => $returns->decide($org, $reviewer, $review->id, $review->binding, 'approved'))->toThrow(ValidationException::class);
        $returns->decide($org, $reviewer, $review->id, $review->binding, 'declined');
        $this->assertDatabaseCount('order_refund_adjustments', 0);
        expect(app(OrderRefundNetSettlement::class)->find($org->id, $order->orderId)?->netReceived)->toBe('600.0000');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        DB::table('journal_lines')->where('entry_id', $entry->id)->where('ledger_account_id', $bank->ledger_account_id)->update(['credit' => '600']);
        $review2 = $submit($transaction->id, $reviewer->id);
        $returns->decide($org, $reviewer, $review2->id, $review2->binding, 'approved');
        expect(app(OrderRefundNetSettlement::class)->find($org->id, $order->orderId)?->netReceived)->toBe('0.0000');
        expect(app(OrderRefundNetSettlement::class)->find($org->id, $order->orderId)?->verifiedReturned)->toBe('600.0000');
        expect(fn () => $submit($transaction->id, $reviewer->id))->toThrow(ValidationException::class);
        $this->assertDatabaseCount('order_refund_adjustments', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('allocations', 1);
        $adjustment = OrderRefundAdjustment::query()->sole();
        expect(fn () => $adjustment->forceFill(['amount' => '599'])->save())->toThrow(LogicException::class);
        expect(fn () => $adjustment->delete())->toThrow(LogicException::class);
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000250_create_manual_refund_return_evidence.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
    }
}
