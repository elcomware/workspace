<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientLearningResults::class)]
interface ClientLearningResults
{
    /** @return array<string,mixed>|null */
    public function read(User $viewer, ?int $grantId, string $search, int $coursePage, int $page, string $tab): ?array;
}
