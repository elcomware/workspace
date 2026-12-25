<?php

namespace App\Contracts\Learning;

use App\Models\Membership;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullFacilitatorNavigation::class)]
interface FacilitatorNavigation
{
    public function assigned(Membership $membership): bool;
}
