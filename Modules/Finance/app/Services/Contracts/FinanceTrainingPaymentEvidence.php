<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\TrainingPaymentEvidence;
use App\Contracts\Finance\VerifiedTrainingPayment;
use App\Contracts\Sales\AcceptedOrders;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Services\AutomaticCheckoutExecutionEvidence;

final readonly class FinanceTrainingPaymentEvidence implements TrainingPaymentEvidence
{
    public function __construct(private AcceptedOrders $orders, private OrderSettlementAuthority $settlements, private AutomaticCheckoutExecutionEvidence $executions) {}

    public function lock(int $organizationId, int $orderId): ?VerifiedTrainingPayment
    {
        if (DB::transactionLevel() < 1 || DB::getDriverName() !== 'pgsql') {
            return null;
        }
        // This authority acquires the canonical organization, order and accounting locks.
        $settlement = $this->settlements->lock($organizationId, $orderId);
        $order = $settlement === null ? null : $this->orders->find($organizationId, $orderId);
        if ($settlement === null || $order === null || $order->origin !== 'training' || $order->fulfilment !== 'service') {
            return null;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->first();
        if ($reservation === null || $reservation->automatic_execution_id === null || $reservation->invoice_id !== $settlement->invoiceId || $reservation->order_line_id !== $order->lineId) {
            return null;
        }
        $execution = $this->executions->find($order, $reservation->automatic_execution_id);
        $observation = HostedCheckoutCaptureObservation::query()->where('organization_id', $organizationId)->where('reservation_id', $reservation->id)->first();
        if ($execution === null || $execution->purpose !== 'training' || $execution->training_seat_digest === null || $observation === null
            || $observation->order_id !== $orderId || $observation->order_line_id !== $order->lineId || $observation->invoice_id !== $settlement->invoiceId) {
            return null;
        }
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $organizationId)->where('reservation_id', $reservation->id)->whereKey($observation->claim_id)->first();
        $proof = $claim === null ? null : HostedCheckoutDispatchPreflight::query()->where('organization_id', $organizationId)->where('claim_id', $claim->id)->whereKey($observation->preflight_id)->first();
        if ($claim === null || $claim->buyer_origin !== 'training' || $claim->proof_kind !== 'training_intent' || $claim->order_line_id !== $order->lineId
            || $proof === null || $proof->training_seat_digest !== $execution->training_seat_digest || $proof->training_consent_digest !== $execution->snapshot_digest
            || $proof->digital_snapshot_digest !== null || $proof->digital_window_digest !== null || $proof->release_readiness_id !== null) {
            return null;
        }

        return new VerifiedTrainingPayment($settlement, $execution->snapshot_digest, $execution->training_seat_digest);
    }
}
