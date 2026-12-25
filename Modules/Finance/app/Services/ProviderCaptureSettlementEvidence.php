<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\VerifiedProviderCaptureProof;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use InvalidArgumentException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\ProviderCapturePosting;

/** Revalidates exactly one posted capture source; provider status alone never becomes settlement. */
final class ProviderCaptureSettlementEvidence
{
    public function __construct(private readonly VerifiedProviderCaptures $captures) {}

    public function payment(ProviderCapturePosting $posting, VerifiedProviderCaptureProof $proof): ?Payment
    {
        if ($posting->organization_id !== $proof->organizationId || $posting->observation_id !== $proof->observationId || $posting->session_id !== $proof->sessionId
            || $posting->preflight_id !== $proof->preflightId || $posting->order_id !== $proof->orderId || $posting->invoice_id !== $proof->invoiceId || $posting->currency !== $proof->currency
            || $posting->capture_identity_digest !== $proof->captureIdentityDigest || ! hash_equals($posting->binding, ProviderCapturePostingIdentity::binding($proof, $posting))
            || $posting->posted_at->isFuture()) {
            return null;
        }
        try {
            if (CheckoutMinorUnits::fromAcceptedDecimal($posting->amount, $proof->minorUnits) !== $proof->amountMinor) {
                return null;
            }
        } catch (InvalidArgumentException) {
            return null;
        }
        $entry = JournalEntry::query()->ofEntity($proof->organizationId, $proof->sellerId)->where('provider_capture_posting_id', $posting->id)->first();
        $payment = Payment::query()->where('organization_id', $proof->organizationId)->where('provider_capture_posting_id', $posting->id)->with('allocations')->first();
        if ($entry === null || $payment === null || $entry->status !== 'posted' || $entry->posted_by !== null || $entry->posted_at === null || ! $entry->posted_at->equalTo($posting->posted_at)
            || $entry->currency !== $proof->currency || $entry->transaction_date->toDateString() !== $posting->posting_date->toDateString() || $entry->reversal_of_id !== null
            || JournalEntry::query()->ofEntity($proof->organizationId, $proof->sellerId)->where('reversal_of_id', $entry->id)->where('status', 'posted')->exists()
            || $payment->recorded_by !== null || $payment->method !== 'provider_capture' || $payment->entry_id !== $entry->id || $payment->legal_entity_id !== $proof->sellerId
            || $payment->account_id !== $proof->accountId || $payment->currency !== $proof->currency || $payment->amount !== $posting->amount || $payment->paid_on->toDateString() !== $posting->posting_date->toDateString()
            || $payment->allocations->count() !== 1 || $payment->allocations->first()?->invoice_id !== $proof->invoiceId || $payment->allocations->first()->amount !== $posting->amount
            || $payment->allocations->first()->organization_id !== $proof->organizationId) {
            return null;
        }
        $lines = $entry->lines()->where('organization_id', $proof->organizationId)->limit(3)->get();
        $debit = $lines->firstWhere('ledger_account_id', $posting->clearing_account_id);
        $credit = $lines->firstWhere('ledger_account_id', $posting->receivable_account_id);
        if ($lines->count() !== 2 || $debit === null || $credit === null || $debit->id === $credit->id || $debit->debit !== $posting->amount || $debit->credit !== '0.0000'
            || $credit->credit !== $posting->amount || $credit->debit !== '0.0000') {
            return null;
        }

        return $payment;
    }

    /** Null means conflicting or unavailable source; empty list means no provider captures.
     * @return list<VerifiedProviderReceiptEvidence>|null
     */
    public function forInvoice(Invoice $invoice, int $orderId): ?array
    {
        $postings = ProviderCapturePosting::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)->where('invoice_id', $invoice->id)->limit(2)->get();
        if ($postings->count() > 1) {
            return null;
        }
        $source = $postings->first();
        if ($source === null) {
            return [];
        }
        $proof = $this->captures->find($invoice->organization_id, $source->observation_id);
        $payment = $proof === null ? null : $this->payment($source, $proof);
        if ($proof === null || $payment === null || $proof->sellerId !== $invoice->legal_entity_id || $proof->accountId !== $invoice->account_id || $proof->currency !== $invoice->currency || ! is_numeric($source->amount)) {
            return null;
        }

        return [new VerifiedProviderReceiptEvidence($payment->id, $source->amount, $source->receivable_account_id, $source->posted_at->copy()->utc()->format('Y-m-d\\TH:i:s.u\\Z'), $source->binding)];
    }
}
