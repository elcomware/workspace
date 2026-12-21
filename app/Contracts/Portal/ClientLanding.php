<?php

namespace App\Contracts\Portal;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientLanding::class)]
interface ClientLanding
{
    /** @return list<SharedProject> */
    public function projects(int $userId): array;

    public function destination(int $userId): ?string;
}
