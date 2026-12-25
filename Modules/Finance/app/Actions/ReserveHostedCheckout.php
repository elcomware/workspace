<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Internal-only reservation. No provider request, payment or public checkout authority. */
final class ReserveHostedCheckout
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly AcceptedOrders $orders,
        private readonly OrderBilling $billing,
        private readonly HostedCheckoutResolver $checkouts,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $orderId): HostedCheckoutReservation
    {
        return DB::transaction(function () use ($organization, $actor, $orderId): HostedCheckoutReservation {
            // Same serialization root as verified receipts and binding creation.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            if (DB::getDriverName() !== 'pgsql' || $orderId <= 0) {
                throw self::unavailable();
            }
            // The authority owns the binding/invoice locks and exact remaining amount.
            $billing = $this->billing->lock($organization->id, $orderId);
            if ($billing === null || $billing->state !== 'collectible') {
                throw self::unavailable();
            }
            $order = $this->orders->find($organization->id, $orderId);
            if ($order === null || ! self::matches($organization->id, $orderId, $billing, $order)) {
                throw self::unavailable();
            }
            try {
                $total = CheckoutMinorUnits::fromAcceptedDecimal($billing->total, $order->minorUnits);
                $received = $billing->verifiedReceived === '0.0000' ? 0 : CheckoutMinorUnits::fromAcceptedDecimal($billing->verifiedReceived, $order->minorUnits);
                $amount = CheckoutMinorUnits::fromAcceptedDecimal($billing->remaining, $order->minorUnits);
                if ($amount !== $total - $received) {
                    throw self::unavailable();
                }
                $request = new CheckoutRequest('checkout_'.bin2hex(random_bytes(24)), $amount, $order->currency);
            } catch (InvalidArgumentException) {
                throw self::unavailable();
            }
            $context = $this->checkouts->selected()->contextForCurrency($order->currency);
            if ($context === null || ! self::validContext($context)) {
                throw self::unavailable();
            }
            $facts = [
                'organization_id' => $organization->id, 'order_id' => $orderId, 'order_line_id' => $order->lineId,
                'purchase_policy_id' => $order->purchasePolicyId, 'publication_hash' => $order->publicationHash,
                'order_reference' => $order->reference, 'invoice_id' => $billing->invoiceId, 'account_id' => $order->accountId,
                'seller_id' => $order->sellerId, 'provider' => $context->provider, 'merchant' => $context->merchant, 'mode' => $context->mode,
                'currency' => $order->currency, 'minor_units' => $order->minorUnits, 'order_total' => $billing->total,
                'verified_received' => $billing->verifiedReceived, 'amount' => $billing->remaining, 'amount_minor' => $request->amountMinor,
                'state' => 'reserved',
            ];
            $existing = HostedCheckoutReservation::query()->where('organization_id', $organization->id)->where('order_id', $orderId)->lockForUpdate()->first();
            if ($existing !== null) {
                // An existing slot is never implicitly replaced, even when current eligibility or configuration changes.
                foreach ($facts as $field => $expected) {
                    if ($existing->getAttribute($field) !== $expected) {
                        throw self::unavailable();
                    }
                }

                return $existing;
            }
            // The exact triple FK additionally prevents a mismatched or nonexistent binding at storage level.
            $reservation = HostedCheckoutReservation::create($facts + [
                'reference' => $request->reference, 'reserved_by' => $actor->id, 'reserved_at' => now(),
            ]);
            $this->audit->record($organization, $actor, 'finance.checkout.reserved', 'hosted_checkout_reservation', $reservation->id, [
                'order_id' => $orderId, 'invoice_id' => $billing->invoiceId, 'currency' => $request->currency,
                'amount_minor' => $request->amountMinor,
            ]);

            return $reservation;
        });
    }

    private static function matches(int $organizationId, int $orderId, OrderBillingSnapshot $billing, AcceptedOrderSnapshot $order): bool
    {
        return $billing->organizationId === $organizationId && $order->organizationId === $organizationId
            && $billing->orderId === $orderId && $order->orderId === $orderId && $billing->invoiceId > 0
            && $billing->accountId === $order->accountId && $order->accountId > 0 && $billing->sellerId === $order->sellerId && $order->sellerId > 0
            && $billing->currency === $order->currency && $billing->minorUnits === $order->minorUnits && $billing->total === $order->total
            && $order->lineId > 0 && $order->purchasePolicyId > 0 && preg_match('/\A[a-f0-9]{64}\z/', $order->publicationHash) === 1
            && $order->reference !== '' && strlen($order->reference) <= 80;
    }

    private static function validContext(CheckoutContext $context): bool
    {
        // Neutral, bounded identifiers only. Never credentials, URLs or provider secrets.
        return preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $context->provider) === 1
            && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $context->merchant) === 1
            && preg_match('/\A[A-Za-z0-9_-]{1,32}\z/', $context->mode) === 1;
    }

    private static function unavailable(): CheckoutUnavailable
    {
        return new CheckoutUnavailable('Hosted checkout is not available.');
    }
}
