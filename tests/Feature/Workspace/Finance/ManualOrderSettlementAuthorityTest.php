<?php

use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceiptReviews;
use Modules\Finance\Services\OrderReceivablePolicies;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class ManualOrderSettlementAuthorityTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_only_full_current_exact_manual_set_with_actual_receivable_and_no_hold_can_witness_settlement(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact manual settlement authority requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-manual-settlement-proof');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $policies = app(OrderReceivablePolicies::class);
        $policy = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        $receivable = app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id);
        $authority = app(OrderSettlementAuthority::class);
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        [$bank, $first] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-PART-ONE');
        $reviews = app(OrderReceiptReviews::class);
        $claim = $reviews->submit($org, $actor, $order->orderId, $bank->id, $first->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-FIRST-REF');
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        $reviews->decide($org, $reviewer, $claim->id, $claim->binding, 'approved');
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        $this->travel(2)->minutes();
        [$bank, $second] = $this->matchedReceiptFixture($org, $actor, $order, '526.0000', 'SYNTHETIC-PART-TWO');
        $claim2 = $reviews->submit($org, $actor, $order->orderId, $bank->id, $second->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-SECOND-REF');
        $reviews->decide($org, $reviewer, $claim2->id, $claim2->binding, 'approved');
        $full = $authority->find($org->id, $order->orderId);
        $this->assertNotNull($full);
        expect($full->total)->toBe('1126.0000')->and($full->verifiedAmount)->toBe('1126.0000')->and($full->revision)->toBe(2)
            ->and($full->verifiedFullAt)->toBe(now('UTC')->format('Y-m-d\TH:i:s.u\Z'));
        expect(DB::transaction(fn () => $authority->lock($org->id, $order->orderId)))->toEqual($full);
        $this->travel(5)->minutes();
        expect($authority->find($org->id, $order->orderId))->toEqual($full); // No retry clock or new source revision.
        $disputes = app(OrderDisputeCases::class);
        $hold = $disputes->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        $disputes->decide($org, $reviewer, $hold->id, $hold->binding, 'dismiss');
        expect($authority->find($org->id, $order->orderId))->toEqual($full);
        // Synthetic direct storage tamper tests actual source integrity after the review.
        $credit = DB::table('journal_lines')->where('entry_id', $second->refresh()->entry_id)->where('ledger_account_id', $accounts['receivable'])->sole();
        DB::table('journal_lines')->where('id', $credit->id)->update(['credit' => '525.0000']);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        DB::table('journal_lines')->where('id', $credit->id)->update(['credit' => '526.0000']);
        $receipt = DB::table('verified_receipts')->where('bank_transaction_id', $second->id)->sole();
        DB::table('verified_receipts')->where('id', $receipt->id)->update(['journal_line_id' => $credit->id]);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        DB::table('verified_receipts')->where('id', $receipt->id)->update(['journal_line_id' => $receipt->journal_line_id]);
        expect($authority->find($org->id, $order->orderId))->toEqual($full);
        // Same-role but different actual receivable subaccount must not authorize this invoice.
        $originalAccount = LedgerAccount::query()->whereKey($accounts['receivable'])->sole();
        $otherReceivable = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $originalAccount->id, $originalAccount->code.'TEST', 'Synthetic separate receivable');
        DB::table('journal_lines')->where('id', $credit->id)->update(['ledger_account_id' => $otherReceivable->id]);
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        DB::table('journal_lines')->where('id', $credit->id)->update(['ledger_account_id' => $originalAccount->id]);
        expect($authority->find($org->id, $order->orderId))->toEqual($full);
        $invoice->refresh()->forceFill(['entry_id' => null])->save();
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        $invoice->forceFill(['entry_id' => $receivable->id])->save();
        expect($authority->find($org->id, $order->orderId))->toEqual($full);
        expect($authority->find($org->id + 1000000, $order->orderId))->toBeNull();
        $invoiceDebit = $receivable->lines()->where('ledger_account_id', $accounts['receivable'])->sole();
        DB::table('journal_lines')->where('id', $invoiceDebit->id)->update(['debit' => '1125.0000']);
        expect($authority->find($org->id, $order->orderId))->toBeNull();
        expect(DB::table('payments')->count())->toBe(2)->and(DB::table('allocations')->count())->toBe(2)->and($invoice->refresh()->status)->toBe('paid');
    }
}
