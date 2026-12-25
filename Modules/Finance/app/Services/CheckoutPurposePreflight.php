<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Distinct dispatch evidence; historical digital/file and fixed-service requirements remain unchanged. */
final readonly class CheckoutPurposePreflight
{
    public function __construct(private CheckoutDigitalPreflight $digital, private AutomaticCheckoutExecutionAuthority $automatic) {}

    /** @return array{digital_snapshot_digest:?string,digital_window_digest:?string,release_readiness_id:?int,training_consent_digest:?string,training_seat_digest:?string}|null */
    public function resolve(AcceptedOrderSnapshot $order, CheckoutBuyerWitness $buyer, HostedCheckoutReservation $reservation): ?array
    {
        if ($order->origin !== 'training') {
            $digital = $this->digital->resolve($order, $buyer, $reservation);

            return $digital === null ? null : $digital + ['training_consent_digest' => null, 'training_seat_digest' => null];
        }
        if ($order->fulfilment !== 'service' || $buyer->origin !== 'training' || $buyer->proofKind !== 'training_intent'
            || $buyer->organizationId !== $order->organizationId || $buyer->orderId !== $order->orderId || $buyer->lineId !== $order->lineId || $buyer->accountId !== $order->accountId
            || $reservation->organization_id !== $order->organizationId || $reservation->order_id !== $order->orderId || $reservation->order_line_id !== $order->lineId
            || $reservation->automatic_execution_id === null) {
            return null;
        }
        $org = Organization::query()->whereKey($order->organizationId)->first();
        $execution = AutomaticCheckoutExecution::query()->where('organization_id', $order->organizationId)->whereKey($reservation->automatic_execution_id)->first();
        if ($org === null || $execution === null || $execution->purpose !== 'training' || $execution->buyer_user_id !== $buyer->buyerUserId
            || $execution->training_seat_digest === null) {
            return null;
        }
        try {
            // Revalidates the independently reviewed policy, exact buyer, order and current active native seat.
            $this->automatic->require($org, $execution, $order->orderId, $buyer);
        } catch (ValidationException) {
            return null;
        }

        return ['digital_snapshot_digest' => null, 'digital_window_digest' => null, 'release_readiness_id' => null,
            'training_consent_digest' => $execution->snapshot_digest, 'training_seat_digest' => $execution->training_seat_digest];
    }
}
