<?php

namespace App\Contracts\Learning;

use App\Models\User;

final class NullClientAssessments implements ClientAssessments
{
    public function view(User $user, int $grant, int $version, ?string $locale): ?array
    {
        return null;
    }

    public function start(User $user, int $grant, int $version, string $locale): bool
    {
        return false;
    }

    public function draft(User $user, int $grant, int $version, int $attempt, int $revision, array $answers): bool
    {
        return false;
    }

    public function submit(User $user, int $grant, int $version, int $attempt, array $answers): bool
    {
        return false;
    }
}
