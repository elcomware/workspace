<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\ConsumedTrainingCheckoutConsent;
use App\Contracts\Learning\TrainingCheckoutSeatAuthority;
use App\Contracts\Learning\TrainingCheckoutSeatEvidence;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class CurrentTrainingCheckoutSeat implements TrainingCheckoutSeatAuthority
{
    public function __construct(private AcceptedOrders $orders, private TrainingCheckoutConsents $consents) {}

    public function lock(Organization $organization, User $buyer, AcceptedOrderSnapshot $order): ?TrainingCheckoutSeatEvidence
    {
        if (DB::transactionLevel() < 1 || $order->organizationId !== $organization->id || $order->origin !== 'training' || $order->fulfilment !== 'service') {
            return null;
        }
        $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
        if ($org === null || $this->orders->find($org->id, $order->orderId) != $order) {
            return null;
        }
        $consumed = $this->consents->forPayment($org, $buyer, $order->orderId);
        if ($consumed === null) {
            return null;
        }
        $seat = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $order->orderId)->lockForUpdate()->first();
        if ($seat === null || $seat->state !== 'held' || Carbon::parse($seat->expires_at) <= now()
            || $seat->settlement_digest !== null || $seat->participant_user_id !== null || $seat->grant_id !== null
            || (int) $seat->line_id !== $order->lineId || (int) $seat->account_id !== $order->accountId
            || (int) $seat->offering_id !== $consumed->offeringId || (int) $seat->policy_id !== $consumed->paidPolicyId
            || (int) $seat->buyer_user_id !== $buyer->id || ! hash_equals($seat->participant_fingerprint, $consumed->participantFingerprint)) {
            return null;
        }
        $expires = Carbon::parse($seat->expires_at)->utc()->toIso8601String();
        $digest = self::digest($consumed, $order, $seat->reference, $expires);

        return new TrainingCheckoutSeatEvidence($org->id, $order->orderId, $order->lineId, $consumed->offeringId, $consumed->releaseId, $consumed->courseNodeId, $expires, $digest, $consumed->digest);
    }

    public static function digest(ConsumedTrainingCheckoutConsent $consumed, AcceptedOrderSnapshot $order, string $reference, string $expires): string
    {
        return hash('sha256', json_encode([
            'version' => 'training-checkout-seat-v1', 'consent' => $consumed->digest,
            'organization' => $order->organizationId, 'order' => $order->orderId, 'line' => $order->lineId,
            'offering' => $consumed->offeringId, 'release' => $consumed->releaseId, 'course' => $consumed->courseNodeId,
            'policy' => $consumed->paidPolicyId, 'seat' => $reference, 'expires' => $expires,
        ], JSON_THROW_ON_ERROR));
    }
}
