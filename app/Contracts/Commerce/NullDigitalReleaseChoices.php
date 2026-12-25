<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullDigitalReleaseChoices implements DigitalReleaseChoices
{
    public function page(User $actor, Organization $organization, string $search = '', ?int $beforeId = null): DigitalReleaseChoicePage
    {
        return new DigitalReleaseChoicePage;
    }

    public function canSelect(User $actor, Organization $organization, int $releaseId): bool
    {
        return false;
    }
}
