<?php

namespace App\Contracts\Support;

final class NullClientSupport implements ClientSupport
{
    public function conversation(int $organizationId, int $projectId): array
    {
        return [];
    }

    public function postMessage(int $organizationId, int $projectId, int $userId, string $body): void {}

    public function requests(int $organizationId, int $projectId, ?int $accessId = null): array
    {
        return [];
    }

    public function openRequest(int $organizationId, int $projectId, ?int $accessId, string $title, string $body): int
    {
        return 0;
    }

    public function reply(int $organizationId, int $projectId, int $requestId, string $author, string $body, bool $fromClient, ?int $accessId = null): bool
    {
        return false;
    }
}
