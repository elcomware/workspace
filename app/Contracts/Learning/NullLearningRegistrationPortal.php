<?php

namespace App\Contracts\Learning;

use App\Models\User;

final class NullLearningRegistrationPortal implements LearningRegistrationPortal
{
    public function offering(User $user, string $key): ?array
    {
        return null;
    }

    public function request(User $user, string $key): bool
    {
        return false;
    }
}
