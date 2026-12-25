<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\ProviderCapturePosting;
use Modules\Finance\Services\ProviderCaptureAccountingContext;
use Modules\Finance\Services\ProviderCapturePostingIdentity;
use Modules\Finance\Services\ProviderCaptureSettlementEvidence;

/** Internal system execution; no caller fields, generic system posting, payout or grant. */
final class PostVerifiedProviderCapture
{
    public function __construct(private readonly ProviderCaptureAccountingContext $context, private readonly VerifiedProviderCaptures $captures, private readonly ProviderCaptureSettlementEvidence $evidence, private readonly EntityMonetaryEvidence $monetary, private readonly ReferenceNumbers $numbers, private readonly AuditTrail $audit) {}

    public function handle(int $organizationId, int $observationId): ?Payment
    {
        if (DB::getDriverName() !== 'pgsql' || $observationId < 1) {
            return null;
        }

        return DB::transaction(function () use ($organizationId, $observationId): ?Payment {
            $org = Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
            if ($org === null) {
                return null;
            }
            $existing = ProviderCapturePosting::query()->where('organization_id', $organizationId)->where('observation_id', $observationId)->lockForUpdate()->first();
            if ($existing !== null) {
                $proof = $this->captures->lock($organizationId, $observationId);

                return $proof === null ? null : $this->evidence->payment($existing, $proof);
            }
            $context = $this->context->lock($organizationId, $observationId);
            if ($context === null) {
                return null;
            }
            $proof = $context->proof;
            $policy = $context->window->policy;
            if ($this->monetary->hasCurrencyMismatch($organizationId, $proof->sellerId, $proof->currency)
                || ProviderCapturePosting::query()->where('capture_identity_digest', $proof->captureIdentityDigest)->exists()) {
                return null;
            }
            $invoice = Invoice::query()->ofEntity($organizationId, $proof->sellerId)->whereKey($proof->invoiceId)->lockForUpdate()->first();
            if ($invoice === null || ! in_array($invoice->status, ['issued', 'partially_paid'], true)) {
                return null;
            }
            $posting = new ProviderCapturePosting([
                'organization_id' => $organizationId, 'observation_id' => $observationId, 'session_id' => $proof->sessionId, 'preflight_id' => $proof->preflightId,
                'order_id' => $proof->orderId, 'invoice_id' => $proof->invoiceId, 'clearing_policy_id' => $policy->id, 'clearing_approval_id' => $policy->approvalId,
                'receivable_entry_id' => $context->receivableEntryId, 'receivable_line_id' => $context->receivableLineId, 'clearing_account_id' => $policy->clearingAccountId,
                'receivable_account_id' => $policy->receivableAccountId, 'capture_identity_digest' => $proof->captureIdentityDigest,
                'currency' => $proof->currency, 'amount' => $context->amount, 'posting_date' => $context->window->postingDate, 'posted_at' => now()->utc()->startOfSecond(),
            ]);
            $posting->binding = ProviderCapturePostingIdentity::binding($proof, $posting);
            $posting->save();
            // Context already locked seller, reviewed clearing/receivable accounts, actual receivable entry and open period.
            // This system-only source supplies exactly two positive, balanced sides; no user-selected journal fields.
            $entry = new JournalEntry([
                'organization_id' => $organizationId, 'legal_entity_id' => $proof->sellerId, 'journal_code' => 'OD', 'period_id' => $context->fiscalPeriodId,
                'reference' => $this->numbers->next($organizationId, 'journal_entry', $context->window->postingDate, $proof->sellerId, 'OD'),
                'transaction_date' => $context->window->postingDate, 'description' => 'Verified provider capture', 'currency' => $proof->currency,
                'status' => 'posted', 'posted_by' => null, 'posted_at' => $posting->posted_at, 'kind' => 'Provider capture',
            ]);
            $entry->forceFill(['provider_capture_posting_id' => $posting->id])->save();
            foreach ([[$policy->clearingAccountId, $context->amount, '0.0000'], [$policy->receivableAccountId, '0.0000', $context->amount]] as [$account, $debit, $credit]) {
                JournalLine::create(['organization_id' => $organizationId, 'entry_id' => $entry->id, 'ledger_account_id' => $account, 'debit' => $debit, 'credit' => $credit]);
            }
            $payment = new Payment([
                'organization_id' => $organizationId, 'legal_entity_id' => $proof->sellerId, 'account_id' => $proof->accountId,
                'reference' => $this->numbers->next($organizationId, 'receipt', $context->window->postingDate), 'external_reference' => null,
                'paid_on' => $context->window->postingDate, 'method' => 'provider_capture', 'currency' => $proof->currency, 'amount' => $context->amount,
                'entry_id' => $entry->id, 'recorded_by' => null,
            ]);
            $payment->forceFill(['provider_capture_posting_id' => $posting->id])->save();
            $allocation = Allocation::create(['organization_id' => $organizationId, 'payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $context->amount]);
            // Context proved exact current remaining amount; all writes share the organization and invoice locks.
            $invoice->forceFill(['status' => 'paid'])->save();
            $this->audit->record($org, null, 'finance.provider_capture.posted', 'provider_capture_posting', $posting->id, [
                'observation_id' => $observationId, 'clearing_policy_id' => $policy->id, 'clearing_approval_id' => $policy->approvalId,
                'journal_entry_id' => $entry->id, 'payment_id' => $payment->id, 'allocation_id' => $allocation->id,
                'invoice_id' => $invoice->id, 'amount' => $context->amount, 'currency' => $proof->currency,
            ]);

            return $payment;
        });
    }
}
