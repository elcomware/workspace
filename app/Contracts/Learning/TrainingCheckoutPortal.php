<?php

namespace App\Contracts\Learning;

use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingCheckoutPortal::class)]
interface TrainingCheckoutPortal
{
    /** Buyer-only seat status, not a named learner's confidential progress.
     * @return array{state:string,self:bool,key:string,grantId:?int}|null
     */
    public function details(Organization $organization, User $buyer, int $orderId): ?array;

    public function available(Organization $organization, User $buyer, string $key): bool;

    public function preview(Organization $organization, User $buyer, string $key, string $participantEmail): ?VerifiedTrainingCheckoutConsent;

    public function accept(Organization $organization, User $buyer, string $key, string $intentId, string $digest): ?TrainingOrderReservation;
}
