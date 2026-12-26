<?php

namespace App\Contracts\Publishing;

final class NullPublishedEditorialState implements PublishedEditorialState
{
    public function forOrganization(int $organizationId): array
    {
        return ['home' => ['en' => 'bootstrap', 'fr' => 'bootstrap'], 'story' => ['en' => 'bootstrap', 'fr' => 'bootstrap']];
    }
}
