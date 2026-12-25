<?php

namespace App\Contracts\Portal;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientPortalHighlights::class)]
interface ClientPortalHighlights
{
    /** @param list<SharedProject> $projects
     * @param  list<array<string,mixed>>  $learning
     * @return array<string,mixed>
     */
    public function forUser(User $user, array $projects, array $learning, ?string $ordersUrl): array;
}
