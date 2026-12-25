<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationInputPreparation::class)]
interface GenerationInputPreparation
{
    /** @param array<string,mixed> $input Current authenticated buyer and supported order-specific schema; never arbitrary markup or client digest. */
    public function prepare(Organization $organization, User $buyer, int $orderId, string $payloadId, #[\SensitiveParameter] array $input): ?ValidatedGenerationPayload;
}
