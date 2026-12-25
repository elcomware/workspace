<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;

/** Exact current accounting eligibility after a durable provider observation. No posting or external transport. */
final class ProviderCaptureAccountingContext
{
    public function __construct(
        private readonly VerifiedProviderCaptures $captures,
        private readonly AcceptedOrders $orders,
        private readonly OrderBilling $billing,
        private readonly LegalEntities $entities,
        private readonly OrderReceivableEvidence $receivables,
        private readonly OrderAccessHolds $holds,
        private readonly ProviderCaptureAccountingPolicy $policy,
        private readonly FiscalCalendar $calendar,
    ) {}

    /** Caller holds this transaction through any eventual posting; no authority until a durable proof binding exists. */
    public function lock(int $organizationId, int $observationId): ?ProviderCaptureAccountingEvidence
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Provider capture context requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || config('finance-provider-capture.enabled') !== true || $observationId < 1
            || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }
        $proof = $this->captures->lock($organizationId, $observationId);
        if ($proof === null || $proof->organizationId !== $organizationId || $proof->observationId !== $observationId || $proof->amountMinor < 1
            || $proof->orderId < 1 || $proof->lineId < 1 || $proof->invoiceId < 1 || $proof->sellerId < 1 || $proof->accountId < 1
            || $proof->reservationId < 1 || $proof->claimId < 1 || $proof->preflightId < 1 || $proof->sessionId < 1 || $proof->minorUnits < 0 || $proof->minorUnits > 4
            || preg_match('/^[a-f0-9]{64}$/D', $proof->captureIdentityDigest) !== 1) {
            return null;
        }
        $order = $this->orders->find($organizationId, $proof->orderId);
        $billing = $this->billing->lock($organizationId, $proof->orderId);
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $proof->orderId || $order->lineId !== $proof->lineId
            || $order->sellerId !== $proof->sellerId || $order->accountId !== $proof->accountId || $order->currency !== $proof->currency || $order->minorUnits !== $proof->minorUnits
            || $billing === null || $billing->state !== 'collectible' || $billing->organizationId !== $organizationId || $billing->orderId !== $proof->orderId
            || $billing->invoiceId !== $proof->invoiceId || $billing->sellerId !== $proof->sellerId || $billing->accountId !== $proof->accountId
            || $billing->currency !== $proof->currency || $billing->minorUnits !== $proof->minorUnits || $billing->total !== $order->total || ! is_numeric($billing->remaining)) {
            // Pending manual source/ambiguity is a review hold, not a reason to discard the durable provider observation.
            return null;
        }
        try {
            if (CheckoutMinorUnits::fromAcceptedDecimal($billing->remaining, $proof->minorUnits) !== $proof->amountMinor) {
                return null;
            }
        } catch (InvalidArgumentException) {
            return null;
        }
        $hold = $this->holds->lock($organizationId, $order->orderId);
        if ($hold === null || $hold->organizationId !== $organizationId || $hold->orderId !== $order->orderId || $hold->lineId !== $order->lineId || $hold->activeCount !== 0) {
            return null;
        }
        $slot = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->whereKey($proof->reservationId)->lockForUpdate()->first();
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $organizationId)->whereKey($proof->claimId)->lockForUpdate()->first();
        $preflight = HostedCheckoutDispatchPreflight::query()->where('organization_id', $organizationId)->whereKey($proof->preflightId)->lockForUpdate()->first();
        // Never read the opaque external token or hosted URL for accounting eligibility.
        $session = HostedCheckoutSession::query()->where('organization_id', $organizationId)->whereKey($proof->sessionId)->lockForUpdate()->first(['id', 'organization_id', 'reservation_id', 'recorded_at']);
        if ($slot === null || $claim === null || $preflight === null || $session === null || $slot->state !== 'session_ready' || $slot->order_id !== $order->orderId || $slot->order_line_id !== $order->lineId
            || $slot->purchase_policy_id !== $order->purchasePolicyId || $slot->publication_hash !== $order->publicationHash || $slot->order_reference !== $order->reference
            || $slot->invoice_id !== $proof->invoiceId || $slot->account_id !== $proof->accountId || $slot->seller_id !== $proof->sellerId || $slot->currency !== $proof->currency
            || $slot->minor_units !== $proof->minorUnits || $slot->amount_minor !== $proof->amountMinor || $slot->order_total !== $order->total || $slot->amount !== $billing->remaining || $slot->verified_received !== $billing->verifiedReceived
            || $slot->provider !== $proof->context->provider || $slot->merchant !== $proof->context->merchant || $slot->mode !== $proof->context->mode
            || $claim->reservation_id !== $slot->id || $claim->order_line_id !== $order->lineId || $preflight->claim_id !== $claim->id || $session->reservation_id !== $slot->id
            || $claim->claimed_at->copy()->utc()->format('Y-m-d\TH:i:sP') !== $proof->possibleCaptureFrom || $preflight->checked_at->getTimestamp() > $claim->claimed_at->getTimestamp()) {
            return null;
        }
        $window = $this->policy->lock($organizationId, $order->sellerId, $order->currency, $proof->context, $proof->possibleCaptureFrom, $proof->observedAt, $proof->providerCapturedAt, $proof->timingBasis);
        if ($window === null || $window->policy->id !== $preflight->clearing_policy_id || $window->policy->version !== $preflight->clearing_policy_version || $window->policy->approvalId !== $preflight->clearing_approval_id
            || $session->recorded_at->copy()->utc()->format('Y-m-d\TH:i:sP') > $window->observedAt) {
            return null;
        }
        $seller = $this->entities->lock($organizationId, $order->sellerId);
        $binding = OrderInvoiceBinding::query()->where('organization_id', $organizationId)->where('order_id', $order->orderId)->where('invoice_id', $proof->invoiceId)->lockForUpdate()->first();
        $invoice = Invoice::query()->ofEntity($organizationId, $order->sellerId)->whereKey($proof->invoiceId)->lockForUpdate()->first();
        $entry = $binding !== null && $invoice !== null ? $this->receivables->verified($order, $invoice, $binding) : null;
        if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency || $entry === null || $entry->id !== $preflight->receivable_entry_id || $invoice->issued_on->toDateString() > $window->postingDate) {
            return null;
        }
        $line = $entry->lines()->where('organization_id', $organizationId)->whereKey($preflight->receivable_line_id)->first();
        if ($line === null || $line->ledger_account_id !== $window->policy->receivableAccountId || $line->debit !== $order->total || $line->credit !== '0.0000') {
            return null;
        }
        $fiscal = $this->calendar->window($organizationId, $order->sellerId, $window->postingDate, $seller->fiscalYearStartMonth);
        $periods = FiscalPeriod::query()->ofEntity($organizationId, $order->sellerId)->where('starts', '<=', $window->postingDate)->where('ends', '>=', $window->postingDate)->lockForUpdate()->limit(2)->get();
        $period = $periods->first();
        if ($fiscal === null || $periods->count() !== 1 || $period === null || $period->status !== 'open' || $period->starts->toDateString() < $fiscal->start || $period->ends->toDateString() > $fiscal->end) {
            return null;
        }

        return new ProviderCaptureAccountingEvidence($proof, $window, $entry->id, $line->id, $period->id, $billing->remaining);
    }
}
