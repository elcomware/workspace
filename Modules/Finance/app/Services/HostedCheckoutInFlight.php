<?php

namespace Modules\Finance\Services;

use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Manual allocation exclusion under the same seller lock. New or unknown nonreserved states remain held. */
final class HostedCheckoutInFlight
{
    public function __construct(private readonly AcceptedOrders $orders) {}

    public function blocksManualAllocation(int $organizationId, int $orderId): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Hosted checkout collision check requires an open caller transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null || $orderId < 1) {
            return true;
        }
        $order = $this->orders->find($organizationId, $orderId);
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $order->lineId < 1) {
            return true;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->lockForUpdate()->first(['id', 'state', 'order_line_id']);
        if ($reservation === null) {
            return false;
        }
        if ($reservation->state !== 'reserved' || $reservation->order_line_id !== $order->lineId) {
            return true;
        }

        // A corrupted state cannot erase an already committed one-time dispatch witness.
        return HostedCheckoutDispatchClaim::query()->where('organization_id', $organizationId)->where('reservation_id', $reservation->id)->exists();
    }
}
