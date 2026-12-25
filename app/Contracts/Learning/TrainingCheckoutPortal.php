<?php

namespace App\Contracts\Learning;

use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingCheckoutPortal::class)]
interface TrainingCheckoutPortal
{
    public function available(Organization $organization, User $buyer, string $key): bool;

    public function preview(Organization $organization, User $buyer, string $key, string $participantEmail): ?VerifiedTrainingCheckoutConsent;

    public function accept(Organization $organization, User $buyer, string $key, string $intentId, string $digest): ?TrainingOrderReservation;
}
