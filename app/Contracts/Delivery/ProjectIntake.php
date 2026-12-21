<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullProjectIntake::class)]
interface ProjectIntake
{
    public function start(ProjectBrief $brief): ?int;

    /** @return array<int,int> Project ids keyed by signed contract id. */
    public function byContract(int $organizationId): array;
}
