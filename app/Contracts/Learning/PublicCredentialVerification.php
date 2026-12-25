<?php

namespace App\Contracts\Learning;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublicCredentialVerification::class)]
interface PublicCredentialVerification
{
    /** @return array<string,mixed>|null Privacy-minimal public proof only. */
    public function verify(string $reference): ?array;
}
