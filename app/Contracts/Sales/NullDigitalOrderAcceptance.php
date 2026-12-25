<?php

namespace App\Contracts\Sales;

use App\Models\Organization;
use App\Models\User;

final class NullDigitalOrderAcceptance implements DigitalOrderAcceptance
{
    public function available(): bool
    {
        return false;
    }

    public function accept(Organization $organization, User $buyer, string $intentId): ?AcceptedDigitalOrderSnapshot
    {
        return null;
    }
}
