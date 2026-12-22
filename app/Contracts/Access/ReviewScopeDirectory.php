<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullReviewScopeDirectory::class)]
interface ReviewScopeDirectory
{
    /**
     * Current unit and team structure, dated assignments, and current account status.
     * Historical lead assignments are not available in Access and must be confirmed.
     *
     * @param  string  $date  ISO local calendar date (YYYY-MM-DD)
     */
    public function onDate(int $organizationId, string $date): ReviewScopeSnapshot;
}
