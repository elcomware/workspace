<?php

namespace App\Contracts\Learning;

use App\Models\Membership;

final class NullFacilitatorNavigation implements FacilitatorNavigation
{
    public function assigned(Membership $membership): bool
    {
        return false;
    }
}
