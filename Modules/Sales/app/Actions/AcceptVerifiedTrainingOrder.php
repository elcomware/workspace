<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Learning\TrainingSeatReservations;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\OrderLineFields;
use Modules\Sales\Services\VerifiedBuyerAccount;

/** The accepted training order and held seat commit together. No payment, checkout or grant. */
final readonly class AcceptVerifiedTrainingOrder implements TrainingOrderAcceptance
{
    public function __construct(
        private VerifiedTrainingCheckoutConsents $consents,
        private AcceptedTrainingOrders $accepted,
        private TrainingSeatReservations $seats,
        private VerifiedBuyerAccount $accounts,
        private ReferenceNumbers $numbers,
        private AuditTrail $audit,
    ) {}

    public function accept(Organization $organization, User $buyer, string $intentId): ?TrainingOrderReservation
    {
        if (DB::getDriverName() !== 'pgsql' || Auth::guard('web')->id() !== $buyer->id || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $intentId) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $intentId): ?TrainingOrderReservation {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $prior = SalesOrder::query()->where('organization_id', $organization->id)->where('request_id', $intentId)->first();
            if ($prior !== null) {
                $order = $this->accepted->find($organization->id, $prior->id);
                if ($order === null || $order->buyerUserId !== $buyer->id || $order->intentId !== $intentId || $this->consents->consumed($organization, $buyer, $prior->id) === null) {
                    return null;
                }
                $hold = $this->seats->reserveAccepted($organization, $buyer, $prior->id);

                return $hold === null ? null : new TrainingOrderReservation($order->order, $hold);
            }
            $consent = $this->consents->lock($organization, $buyer, $intentId);
            if ($consent === null || $consent->acceptedAt === null) {
                return null;
            }
            $account = $this->accounts->resolve($organization, $buyer);
            if ($account === null) {
                return null;
            }
            $purchase = $consent->purchase;
            $acceptedAt = CarbonImmutable::parse($consent->acceptedAt);
            $order = SalesOrder::query()->create([
                'organization_id' => $organization->id, 'origin' => 'training',
                'account_id' => $account->account_id, 'commerce_buyer_id' => $account->id, 'buyer_email_fingerprint' => $consent->buyerFingerprint,
                'seller_id' => $purchase->sellerId, 'reference' => $this->numbers->next($organization->id, 'sales_order', today()->toDateString()),
                'request_id' => $intentId, 'request_hash' => $consent->digest, 'currency' => $purchase->currency,
                'minor_units' => $purchase->minorUnits, 'net' => $purchase->net, 'tax' => $purchase->tax, 'total' => $purchase->total,
                'status' => 'accepted', 'revision' => 1, 'accepted_at' => $acceptedAt, 'buyer_accepted_on' => $acceptedAt->toDateString(), 'acceptance_reference' => $intentId,
            ]);
            SalesOrderLine::query()->create([
                'organization_id' => $organization->id, 'sales_order_id' => $order->id,
                ...OrderLineFields::from($purchase), 'origin' => 'training',
            ]);
            $accepted = $this->accepted->find($organization->id, $order->id);
            if ($accepted === null || ! $this->consents->markConsumed($organization, $buyer, $intentId, $order->id, $consent->digest)) {
                $this->unavailable();
            }
            $hold = $this->seats->reserveAccepted($organization, $buyer, $order->id, initial: true);
            if ($hold === null || $hold->state !== 'held') {
                // Roll back the accepted order, new buyer association and consumed
                // consent. A full course must never become a collectible order.
                $this->unavailable();
            }
            $this->audit->record($organization, null, 'sales.order.training_accepted', 'sales_order', $order->id, ['buyer_user_id' => $buyer->id, 'policy_id' => $purchase->id]);

            return new TrainingOrderReservation($accepted->order, $hold);
        });
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['training' => __('Training reservation is unavailable.')]);
    }
}
