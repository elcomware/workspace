<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Services\CheckoutDigitalPreflight;
use Modules\Finance\Services\CheckoutDispatchPermit;
use Modules\Finance\Services\CheckoutFinancePreflight;
use Modules\Finance\Services\HostedCheckoutSessionVault;

/** Internal pre-dispatch claim only. A future worker must claim at top level and perform I/O only after commit. */
final class ClaimHostedCheckout
{
    public function __construct(
        private readonly BuyerOrderAccess $buyers,
        private readonly AcceptedOrders $orders,
        private readonly OrderBilling $billing,
        private readonly OrderAccessHolds $holds,
        private readonly HostedCheckoutResolver $checkouts,
        private readonly HostedCheckoutSessionVault $vault,
        private readonly CheckoutFinancePreflight $preflight,
        private readonly CheckoutDigitalPreflight $digital,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, User $buyer, int $orderId): ?CheckoutDispatchPermit
    {
        if (DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.dispatch_enabled') !== true || $orderId < 1) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId): ?CheckoutDispatchPermit {
            $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
            if ($org === null) {
                return null;
            }
            // Cheap replay rejection. With the seller lock held, re-lock the exact slot after buyer/billing authority.
            $slot = HostedCheckoutReservation::query()->where('organization_id', $org->id)->where('order_id', $orderId)->first(['id', 'state']);
            if ($slot === null || $slot->state !== 'reserved') {
                return null;
            }
            $witness = $this->buyers->lockForCheckout($buyer, $org->id, $orderId);
            if ($witness === null || $witness->organizationId !== $org->id || $witness->orderId !== $orderId || $witness->buyerUserId !== $buyer->id) {
                return null;
            }
            $billing = $this->billing->lock($org->id, $orderId);
            if ($billing === null || $billing->state !== 'collectible') {
                return null;
            }
            $order = $this->orders->find($org->id, $orderId);
            if ($order === null || ! self::buyerMatches($witness, $order)) {
                return null;
            }
            $holds = $this->holds->lock($org->id, $orderId);
            if ($holds === null || $holds->organizationId !== $org->id || $holds->orderId !== $orderId || $holds->lineId !== $order->lineId || $holds->activeCount !== 0 || $holds->revision < 0) {
                return null;
            }
            $reservation = HostedCheckoutReservation::query()->where('organization_id', $org->id)->where('order_id', $orderId)->whereKey($slot->id)->lockForUpdate()->first();
            if ($reservation === null || $reservation->state !== 'reserved' || ! self::stillMatches($reservation, $billing, $order)
                || HostedCheckoutDispatchClaim::query()->where('organization_id', $org->id)->where('reservation_id', $reservation->id)->exists()) {
                return null;
            }
            try {
                $amount = CheckoutMinorUnits::fromAcceptedDecimal($billing->remaining, $order->minorUnits);
                $total = CheckoutMinorUnits::fromAcceptedDecimal($billing->total, $order->minorUnits);
                $received = $billing->verifiedReceived === '0.0000' ? 0 : CheckoutMinorUnits::fromAcceptedDecimal($billing->verifiedReceived, $order->minorUnits);
                if ($amount !== $total - $received || $reservation->amount_minor !== $amount) {
                    return null;
                }
                $request = new CheckoutRequest($reservation->reference, $amount, $order->currency);
            } catch (InvalidArgumentException) {
                return null;
            }
            // New claims only: current explicitly selected adapter must still match the immutable reservation.
            // Initial operational gate is sandbox-only; live activation is a separate reviewed change.
            $context = $this->checkouts->selected()->contextForCurrency($order->currency);
            if ($context === null || $context->mode !== 'sandbox' || $context->provider !== $reservation->provider
                || $context->merchant !== $reservation->merchant || $context->mode !== $reservation->mode) {
                return null;
            }
            $digital = $this->digital->resolve($order, $witness);
            $preflight = $digital === null ? null : $this->preflight->resolve($order, $billing, $context);
            if ($digital === null || $preflight === null || ! $this->vault->prepareLookupWitness()) {
                return null;
            }
            $claim = HostedCheckoutDispatchClaim::create([
                'organization_id' => $org->id, 'reservation_id' => $reservation->id, 'buyer_user_id' => $buyer->id,
                'buyer_origin' => $witness->origin, 'proof_kind' => $witness->proofKind, 'proof_reference' => $witness->proofReference,
                'order_line_id' => $order->lineId, 'hold_revision' => $holds->revision, 'claimed_at' => now(),
            ]);
            $evidence = HostedCheckoutDispatchPreflight::create($preflight + $digital + ['organization_id' => $org->id, 'claim_id' => $claim->id]);
            $reservation->forceFill(['state' => 'dispatching'])->save();
            $this->audit->record($org, null, 'finance.checkout.dispatch_claimed', 'hosted_checkout_reservation', $reservation->id, [
                'claim_id' => $claim->id, 'order_id' => $orderId, 'hold_revision' => $holds->revision, 'origin' => $witness->origin,
            ]);

            // Only the fresh transition returns a permit. No repeat can authorize another create.
            return new CheckoutDispatchPermit($org->id, $reservation->id, $claim->id, $evidence->id, $request, $context);
        });
    }

    private static function buyerMatches(CheckoutBuyerWitness $buyer, AcceptedOrderSnapshot $order): bool
    {
        if ($buyer->organizationId !== $order->organizationId || $buyer->orderId !== $order->orderId || $buyer->lineId !== $order->lineId || $buyer->accountId !== $order->accountId || $buyer->origin !== $order->origin) {
            return false;
        }

        return match ($buyer->origin) {
            'fixed_request' => $buyer->proofKind === 'fixed_binding' && preg_match('/\A[1-9][0-9]{0,18}\z/', $buyer->proofReference) === 1,
            'digital' => $buyer->proofKind === 'digital_intent' && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $buyer->proofReference) === 1,
            default => false,
        };
    }

    private static function stillMatches(HostedCheckoutReservation $reservation, OrderBillingSnapshot $billing, AcceptedOrderSnapshot $order): bool
    {
        return $billing->organizationId === $reservation->organization_id && $order->organizationId === $reservation->organization_id
            && $billing->orderId === $reservation->order_id && $order->orderId === $reservation->order_id && $order->lineId === $reservation->order_line_id
            && $billing->invoiceId === $reservation->invoice_id && $billing->accountId === $reservation->account_id && $order->accountId === $reservation->account_id
            && $billing->sellerId === $reservation->seller_id && $order->sellerId === $reservation->seller_id
            && $order->purchasePolicyId === $reservation->purchase_policy_id && $order->publicationHash === $reservation->publication_hash && $order->reference === $reservation->order_reference
            && $billing->currency === $reservation->currency && $order->currency === $reservation->currency && $billing->minorUnits === $reservation->minor_units && $order->minorUnits === $reservation->minor_units
            && $billing->total === $reservation->order_total && $order->total === $reservation->order_total
            && $billing->verifiedReceived === $reservation->verified_received && $billing->remaining === $reservation->amount;
    }
}
