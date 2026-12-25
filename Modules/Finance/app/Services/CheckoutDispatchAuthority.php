<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;

/** Recheck the same durable fresh permit immediately before outside-service create. Never issues a second permit. */
final class CheckoutDispatchAuthority
{
    public function __construct(
        private readonly BuyerOrderAccess $buyers,
        private readonly AcceptedOrders $orders,
        private readonly OrderBilling $billing,
        private readonly OrderAccessHolds $holds,
        private readonly CheckoutPurposePreflight $purpose,
        private readonly CheckoutFinancePreflight $finance,
        private readonly HostedCheckoutResolver $checkouts,
        private readonly HostedCheckoutSessionVault $vault,
    ) {}

    public function provider(Organization $organization, User $buyer, CheckoutDispatchPermit $permit): ?HostedCheckout
    {
        if (DB::transactionLevel() !== 0 || DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.dispatch_enabled') !== true
            || $permit->organizationId !== $organization->id || $permit->context->mode !== 'sandbox') {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $permit): ?HostedCheckout {
            $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
            if ($org === null) {
                return null;
            }
            $reservation = HostedCheckoutReservation::query()->where('organization_id', $org->id)->whereKey($permit->reservationId)->lockForUpdate()->first();
            if ($reservation === null || $reservation->state !== 'dispatching' || $reservation->reference !== $permit->request->reference
                || $reservation->amount_minor !== $permit->request->amountMinor || $reservation->currency !== $permit->request->currency
                || $reservation->provider !== $permit->context->provider || $reservation->merchant !== $permit->context->merchant || $reservation->mode !== $permit->context->mode
                || HostedCheckoutSession::query()->where('organization_id', $org->id)->where('reservation_id', $reservation->id)->exists()) {
                return null;
            }
            $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $org->id)->where('reservation_id', $reservation->id)->whereKey($permit->claimId)->first();
            $proof = HostedCheckoutDispatchPreflight::query()->where('organization_id', $org->id)->where('claim_id', $permit->claimId)->whereKey($permit->preflightId)->first();
            if ($claim === null || $proof === null || $claim->buyer_user_id !== $buyer->id || $claim->order_line_id !== $reservation->order_line_id
                || $proof->checked_at->gt($claim->claimed_at) || $claim->claimed_at->isFuture()) {
                return null;
            }
            $witness = $this->buyers->lockForCheckout($buyer, $org->id, $reservation->order_id);
            if ($witness === null || $witness->organizationId !== $org->id || $witness->orderId !== $reservation->order_id || $witness->lineId !== $reservation->order_line_id
                || $witness->accountId !== $reservation->account_id || $witness->buyerUserId !== $buyer->id || $witness->origin !== $claim->buyer_origin
                || $witness->proofKind !== $claim->proof_kind || $witness->proofReference !== $claim->proof_reference) {
                return null;
            }
            $bill = $this->billing->lock($org->id, $reservation->order_id);
            $order = $this->orders->find($org->id, $reservation->order_id);
            if ($bill === null || $bill->state !== 'collectible' || $order === null || $order->origin !== $witness->origin || ! CheckoutReservationFacts::matches($reservation, $bill, $order)) {
                return null;
            }
            $holds = $this->holds->lock($org->id, $reservation->order_id);
            if ($holds === null || $holds->organizationId !== $org->id || $holds->orderId !== $reservation->order_id || $holds->lineId !== $reservation->order_line_id
                || $holds->activeCount !== 0 || $holds->revision !== $claim->hold_revision) {
                return null;
            }
            // A new create uses today's selected adapter only if it still has the exact committed context.
            $provider = $this->checkouts->selected();
            $context = $provider->contextForCurrency($order->currency);
            if ($context === null || $context != $permit->context) {
                return null;
            }
            $purpose = $this->purpose->resolve($order, $witness, $reservation);
            $finance = $purpose === null ? null : $this->finance->resolve($order, $bill, $context);
            if ($purpose === null || $finance === null || ! $this->vault->prepareLookupWitness()) {
                return null;
            }
            unset($finance['checked_at']);
            foreach ($finance + $purpose as $field => $value) {
                if ($proof->getAttribute($field) !== $value) {
                    return null;
                }
            }

            return $provider;
        });
    }
}
