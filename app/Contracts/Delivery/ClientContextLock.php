<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientContextLock::class)]
interface ClientContextLock
{
    /** Caller owns the transaction; returns false when locking/current account cannot be verified. */
    public function lockClientContext(int $organizationId, int $projectId, int $expectedAccountId): bool;
}
