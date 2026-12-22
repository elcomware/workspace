<?php

namespace App\Contracts\People;

final class NullReviewStaffDirectory implements ReviewStaffDirectory
{
    public function onDate(int $organizationId, string $date): array
    {
        return [];
    }
}
