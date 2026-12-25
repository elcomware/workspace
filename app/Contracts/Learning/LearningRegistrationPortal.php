<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullLearningRegistrationPortal::class)]
interface LearningRegistrationPortal
{
    /** @return array<string,mixed>|null */
    public function offering(User $user, string $key): ?array;

    /** @return array{reference:string,token:?string,expiresAt:?string,state:string}|null */
    public function reserve(User $user, string $key, string $orderReference, string $participantEmail): ?array;

    /** @return array{state:string,grantId:?int}|null */
    public function claim(User $user, string $key, string $reference, string $token): ?array;

    public function request(User $user, string $key): bool;
}
