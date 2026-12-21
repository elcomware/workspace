<?php

namespace App\Contracts\Documents;

use App\Models\Membership;
use App\Models\Organization;
use RuntimeException;

final class NullLetterDrafts implements LetterDrafts
{
    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int
    {
        throw new RuntimeException('Letters need the Documents module, which is not enabled.');
    }
}
