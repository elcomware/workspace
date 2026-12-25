<?php

namespace App\Contracts\Support;

final class NullClientSupport implements ClientSupport
{
    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool
    {
        // An unavailable module is not proof that its historical records are absent.
        return false;
    }

    public function conversation(int $organizationId, int $projectId): array
    {
        return [];
    }

    public function postMessage(int $organizationId, int $projectId, int $expectedAccountId, int $userId, string $body): void {}

    public function requests(int $organizationId, int $projectId, ?int $accessId = null): array
    {
        return [];
    }

    /** @return list<SupportRequest> Ticket summaries without replies. */
    public function requestSummaries(int $organizationId, int $projectId, int $accessId): array
    {
        return [];
    }

    public function latestRequestSummary(int $organizationId, int $projectId, int $accessId): ?array
    {
        return null;
    }

    /** @return array{replies:list<ConversationMessage>,olderBefore:?string}|null */
    public function visibleReplyPage(int $organizationId, int $projectId, int $accessId, int $ticketId, ?int $before = null): ?array
    {
        return null;
    }

    public function hasVisibleTicketAsset(int $organizationId, int $projectId, int $accessId, int $ticketId, int $assetId): bool
    {
        return false;
    }

    public function openRequest(int $organizationId, int $projectId, int $expectedAccountId, ?int $accessId, string $title, string $body): int
    {
        return 0;
    }

    public function reply(int $organizationId, int $projectId, int $requestId, string $author, string $body, bool $fromClient, ?int $accessId = null): bool
    {
        return false;
    }
}
