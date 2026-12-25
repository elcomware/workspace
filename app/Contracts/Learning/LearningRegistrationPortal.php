<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullLearningRegistrationPortal::class)]
interface LearningRegistrationPortal
{
    /** @return array<string,mixed>|null */
    public function offering(User $user, string $key): ?array;

    public function request(User $user, string $key): bool;
}
