<?php

namespace App\Contracts\Delivery;

final class NullProjectIntake implements ProjectIntake
{
    public function start(ProjectBrief $brief): ?int
    {
        return null;
    }

    public function byContract(int $organizationId): array
    {
        return [];
    }
}
