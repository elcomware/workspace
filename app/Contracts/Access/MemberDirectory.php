<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * Display names of an organisation's active workspace members.
 * Implemented by the Access module (member profiles).
 */
#[Bind(NullMemberDirectory::class)]
interface MemberDirectory
{
    /** @return array<int, string> Display name keyed by membership id, for active members in id order. */
    public function displayNames(int $organizationId): array;
}
