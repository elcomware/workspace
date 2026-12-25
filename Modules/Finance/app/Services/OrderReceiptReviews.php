<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceiptReview;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\Contracts\FinanceOrderBilling;

/** Staff-only manual receipt review. No buyer upload or unauthorised automatic release. */
final class OrderReceiptReviews
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly FinanceOrderBilling $billing,
        private readonly AcceptedOrders $orders,
        private readonly OrderReceiptAuthority $authority,
        private readonly VerifyBankReceipt $verify,
    ) {}

    public function submit(Organization $org, Membership $actor, int $orderId, int $bankId, int $transactionId, int $reviewerId, string $payer, string $evidence): OrderReceiptReview
    {
        return DB::transaction(function () use ($org, $actor, $orderId, $bankId, $transactionId, $reviewerId, $payer, $evidence): OrderReceiptReview {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $billing = $this->billing->lock($org->id, $orderId);
            $order = $this->orders->find($org->id, $orderId);
            $payer = trim($payer);
            $evidence = trim($evidence);
            if ($billing === null || $order === null || $order->origin !== 'fixed_request' || $order->fulfilment !== 'service' || $billing->state !== 'collectible'
                || OrderReceiptReview::query()->where('organization_id', $org->id)->where('order_id', $orderId)->where('status', 'approved')->count() >= 100
                || ! preg_match("/^[\\p{L}\\p{N}\\p{M} .,&’'()\\-]{2,120}$/uD", $payer)
                || ! preg_match('/^[a-zA-Z0-9_ .:()\\/-]{3,160}$/D', $evidence)) {
                $this->invalid();
            }
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id), 'id'), true)) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $bank = BankAccount::query()->ofEntity($org->id, $billing->sellerId)->whereKey($bankId)->lockForUpdate()->first();
            $transaction = BankTransaction::query()->where('organization_id', $org->id)->where('bank_id', $bankId)->whereKey($transactionId)->lockForUpdate()->first();
            $match = BankTransactionMatch::query()->where('organization_id', $org->id)->where('bank_transaction_id', $transactionId)->first();
            $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->first();
            $entry = $transaction === null || $transaction->entry_id === null ? null : JournalEntry::query()->ofEntity($org->id, $billing->sellerId)->whereKey($transaction->entry_id)->lockForUpdate()->first();
            if ($link === null || $bank === null || $transaction === null || $match === null || $entry === null
                || $bank->currency !== $billing->currency || $entry->currency !== $billing->currency || $entry->status !== 'posted'
                || $entry->reversal_of_id !== null || $entry->transaction_date->toDateString() !== $transaction->booked_on->toDateString()
                || ! is_numeric($transaction->amount) || ! is_numeric($billing->remaining)
                || bccomp($transaction->amount, '0', 4) <= 0 || bccomp($transaction->amount, $billing->remaining, 4) > 0
                || bccomp($transaction->amount, bcadd($transaction->amount, '0', $billing->minorUnits), 4) !== 0
                || OrderReceiptReview::query()->where('organization_id', $org->id)->where('bank_transaction_id', $transactionId)->exists()
                || VerifiedReceipt::query()->where('organization_id', $org->id)->where('bank_transaction_id', $transactionId)->exists()) {
                $this->invalid();
            }
            $review = OrderReceiptReview::create([
                'organization_id' => $org->id, 'order_id' => $orderId, 'invoice_id' => $billing->invoiceId, 'bank_id' => $bankId,
                'bank_transaction_id' => $transactionId, 'bank_match_id' => $match->id, 'journal_entry_id' => $entry->id,
                'account_id' => $billing->accountId, 'amount' => $transaction->amount, 'currency' => $billing->currency,
                'payer' => $payer, 'evidence' => $evidence, 'source_binding' => OrderReceiptAuthority::sourceBinding($link, $bank, $transaction, $match, $entry),
                'requester_id' => $actor->id, 'reviewer_id' => $reviewerId, 'status' => 'pending', 'requested_at' => now(),
            ]);
            $binding = OrderReceiptAuthority::reviewBinding($review);
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $review->forceFill(['binding' => $binding, 'approval_id' => $approval])->save();
            $this->record($org, $actor, $review, 'submitted');

            return $review;
        });
    }

    /** @return array{payer:string,evidence:string,binding:string,amount:string,currency:string,orderId:int,invoiceId:int,accountId:int,bankTransactionId:int,sourceReference:string,bookedOn:string,sourceStillMatches:bool,allocationBlocked:bool} */
    public function review(Organization $org, Membership $actor, int $id): array
    {
        return DB::transaction(function () use ($org, $actor, $id): array {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $review = OrderReceiptReview::query()->where('organization_id', $org->id)->whereKey($id)->where('status', 'pending')->firstOrFail();
            abort_unless($review->reviewer_id === $actor->id, 404);
            $this->assertBinding($review);
            $invoice = Invoice::query()->where('organization_id', $org->id)->whereKey($review->invoice_id)->firstOrFail();
            $source = BankTransaction::query()->where('organization_id', $org->id)->whereKey($review->bank_transaction_id)->firstOrFail();
            $this->record($org, $actor, $review, 'opened');

            return ['payer' => $review->payer, 'evidence' => $review->evidence, 'binding' => (string) $review->binding, 'amount' => $review->amount,
                'currency' => $review->currency, 'orderId' => $review->order_id, 'invoiceId' => $review->invoice_id, 'accountId' => $review->account_id,
                'bankTransactionId' => $review->bank_transaction_id, 'sourceReference' => $source->reference,
                'bookedOn' => $source->booked_on->toDateString(), 'sourceStillMatches' => $this->authority->currentSource($review, $invoice),
                'allocationBlocked' => $this->authority->blocksNewManualAllocation($invoice)];
        });
    }

    public function decide(Organization $org, Membership $actor, int $id, string $binding, string $decision): OrderReceiptReview
    {
        return DB::transaction(function () use ($org, $actor, $id, $binding, $decision): OrderReceiptReview {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $review = OrderReceiptReview::query()->where('organization_id', $org->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($review->reviewer_id === $actor->id, 404);
            $this->assertBinding($review);
            if ($review->status !== 'pending' || ! hash_equals((string) $review->binding, $binding) || ! in_array($decision, ['approved', 'rejected'], true)) {
                $this->invalid();
            }
            $billing = $this->billing->lockForReview($org->id, $review->order_id, $review->id);
            $invoice = Invoice::query()->where('organization_id', $org->id)->whereKey($review->invoice_id)->lockForUpdate()->firstOrFail();
            if ($decision === 'approved' && $this->authority->blocksNewManualAllocation($invoice)) {
                // Keep the review pending; its independently matched source remains intact.
                throw ValidationException::withMessages(['receipt' => __('Online checkout is unresolved. Keep the bank evidence pending for reconciliation.')]);
            }
            if ($decision === 'approved' && ($billing === null || $billing->state !== 'collectible'
                || $billing->invoiceId !== $invoice->id || ! is_numeric($review->amount) || ! is_numeric($billing->remaining) || bccomp($review->amount, $billing->remaining, 4) > 0
                || ! $this->authority->currentSource($review, $invoice))) {
                $this->invalid();
            }
            $state = $this->approvals->decideConfiguration($org, $actor, (int) $review->approval_id, $binding, $decision);
            if ($state !== $decision) {
                $this->invalid();
            }
            $review->forceFill(['status' => $decision, 'decided_at' => now()])->save();
            if ($decision === 'approved') {
                // Verification and allocation are atomic with independent approval. A failure rolls it all back.
                $this->verify->handle($org, $actor->user, $invoice->id, $review->bank_id, $review->bank_transaction_id, [
                    'entity_id' => $billing->sellerId, 'account_id' => $billing->accountId, 'currency' => $billing->currency,
                    'amount' => $review->amount, 'minor_units' => $billing->minorUnits,
                ], $review->id);
            }
            $this->record($org, $actor, $review, $decision);

            return $review;
        });
    }

    private function assertBinding(OrderReceiptReview $review): void
    {
        if ($review->binding === null || $review->approval_id === null || ! hash_equals($review->binding, OrderReceiptAuthority::reviewBinding($review))) {
            $this->invalid();
        }
        $state = $this->approvals->configurationState($review->organization_id, $review->approval_id, $review->binding);
        if ($state === null || $state['status'] !== $review->status || $state['requesterId'] !== $review->requester_id || $state['reviewerId'] !== $review->reviewer_id) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, OrderReceiptReview $review, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.order_receipt.'.$event, 'order_receipt_review', $review->id, [
            'order_id' => $review->order_id, 'invoice_id' => $review->invoice_id, 'bank_transaction_id' => $review->bank_transaction_id,
        ]);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['receipt' => __('The receipt needs independent evidence matching this order and buyer.')]);
    }
}
