<?php

namespace App\Contracts\Access;

final class NullReviewScopeDirectory implements ReviewScopeDirectory
{
    public function onDate(int $organizationId, string $date): ReviewScopeSnapshot
    {
        return new ReviewScopeSnapshot([], [], []);
    }
}
