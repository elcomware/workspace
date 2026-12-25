<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullGenerationInputPreparation implements GenerationInputPreparation
{
    public function prepare(Organization $organization, User $buyer, int $orderId, string $payloadId, #[\SensitiveParameter] array $input): ?ValidatedGenerationPayload
    {
        return null;
    }
}
