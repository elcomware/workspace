<?php

namespace App\Contracts\Sales;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullDigitalOrderAcceptance::class)]
interface DigitalOrderAcceptance
{
    /** Actual canonical order acceptance adapter is installed; not payment or offer eligibility. */
    public function available(): bool;

    /** Caller authenticates the buyer; the implementation re-verifies an exact durable intent. Not payment or checkout authority. */
    public function accept(Organization $organization, User $buyer, string $intentId): ?AcceptedDigitalOrderSnapshot;
}
