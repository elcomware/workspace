<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedEditorialState::class)]
interface PublishedEditorialState
{
    /** @return array{home:array<string,string>,story:array<string,string>} */
    public function forOrganization(int $organizationId): array;
}
