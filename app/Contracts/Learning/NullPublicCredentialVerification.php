<?php

namespace App\Contracts\Learning;

final class NullPublicCredentialVerification implements PublicCredentialVerification
{
    public function verify(string $reference): ?array
    {
        return null;
    }
}
