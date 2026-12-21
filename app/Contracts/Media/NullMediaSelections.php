<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use Illuminate\Validation\ValidationException;

final class NullMediaSelections implements MediaSelections
{
    public function resolve(Membership $actor, string $space, int $itemId, bool $image = true): array
    {
        throw ValidationException::withMessages(['media' => 'Media library unavailable.']);
    }

    public function sync(Membership $actor, string $type, int $id, string $group, array $versions): void
    {
        if ($versions !== []) {
            throw ValidationException::withMessages(['media' => 'Media library unavailable.']);
        }
    }
}
