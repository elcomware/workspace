<?php

namespace Modules\Learning\Services;

use App\Contracts\Finance\TrainingCheckoutAvailability;
use App\Contracts\Learning\TrainingCheckoutPortal;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsent;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class TrainingCheckoutPortalDirectory implements TrainingCheckoutPortal
{
    public function __construct(private TrainingCheckoutConsents $consents, private TrainingCheckoutAvailability $finance, private TrainingOrderAcceptance $orders) {}

    public function available(Organization $organization, User $buyer, string $key): bool
    {
        return config('workspace.training_checkout_enabled') === true && DB::transaction(fn () => $this->ready($organization, $buyer, $key));
    }

    public function preview(Organization $organization, User $buyer, string $key, #[\SensitiveParameter] string $participantEmail): ?VerifiedTrainingCheckoutConsent
    {
        return DB::transaction(fn () => $this->ready($organization, $buyer, $key) ? $this->consents->begin($buyer, $key, $participantEmail) : null);
    }

    public function accept(Organization $organization, User $buyer, string $key, string $intentId, string $digest): ?TrainingOrderReservation
    {
        return DB::transaction(function () use ($organization, $buyer, $key, $intentId, $digest): ?TrainingOrderReservation {
            if (! $this->ready($organization, $buyer, $key)) {
                return null;
            }
            $offeringId = DB::table('learning_offerings')->where('organization_id', $organization->id)->where('public_key', $key)->value('id');
            if ($offeringId === null || ! DB::table('learning_checkout_intents')->where('organization_id', $organization->id)->where('offering_id', $offeringId)->where('id', $intentId)->where('buyer_user_id', $buyer->id)->exists()) {
                return null;
            }
            $consent = $this->consents->confirm($buyer, $intentId, $digest);
            if ($consent === null || $consent->organizationId !== $organization->id || $consent->offeringId !== (int) $offeringId) {
                return null;
            }

            return $this->orders->accept($organization, $buyer, $intentId);
        });
    }

    private function ready(Organization $organization, User $buyer, string $key): bool
    {
        if (config('workspace.training_checkout_enabled') !== true || config('session.driver') === 'cookie') {
            return false;
        }
        $purchase = $this->consents->currentPurchase($organization, $buyer, $key);

        return $purchase !== null && $this->finance->ready($purchase);
    }
}
