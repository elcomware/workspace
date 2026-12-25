<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/** Authorized staff review metadata, never current byte eligibility or buyer access. */
#[Bind(NullDigitalReleaseChoices::class)]
interface DigitalReleaseChoices
{
    public function page(User $actor, Organization $organization, string $search = '', ?int $beforeId = null): DigitalReleaseChoicePage;

    /** Check one candidate's current visibility before the caller independently verifies its eligibility. */
    public function canSelect(User $actor, Organization $organization, int $releaseId): bool;
}
