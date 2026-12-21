<?php

namespace App\Contracts\Sales;

final class NullClientCorrespondence implements ClientCorrespondence
{
    public function clients(int $organizationId): array
    {
        return [];
    }

    public function proposals(int $organizationId): array
    {
        return [];
    }
}
