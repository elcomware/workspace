<?php

namespace Modules\Finance\Services;

use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Exact immutable reservation alignment shared by readiness and fresh dispatch claim. */
final class CheckoutReservationFacts
{
    public static function matches(HostedCheckoutReservation $reservation, OrderBillingSnapshot $billing, AcceptedOrderSnapshot $order): bool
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
