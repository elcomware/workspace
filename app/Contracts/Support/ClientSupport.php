<?php

namespace App\Contracts\Support;

use Illuminate\Container\Attributes\Bind;

/**
 * The client-facing side of support: the project conversation with the team
 * and the client's support requests. Used by the client portal and the
 * delivery client preview.
 * Implemented by the Support module.
 */
#[Bind(NullClientSupport::class)]
interface ClientSupport
{
    /** True only when this module confirms no retained client-facing history for the project. */
    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool;

    /** @return list<ConversationMessage> Client-visible project messages, oldest first. */
    public function conversation(int $organizationId, int $projectId): array;

    /** Posts to the project's client conversation, starting it when needed. */
    public function postMessage(int $organizationId, int $projectId, int $expectedAccountId, int $userId, string $body): void;

    /** @return list<SupportRequest> The project's requests, newest first. */
    public function requests(int $organizationId, int $projectId, ?int $accessId = null): array;

    /** @return list<SupportRequest> Ticket summaries without replies. */
    public function requestSummaries(int $organizationId, int $projectId, int $accessId): array;

    /** @return array{id:int,title:string,status:string,at:string}|null Latest request metadata for this exact portal access. */
    public function latestRequestSummary(int $organizationId, int $projectId, int $accessId): ?array;

    /** @return array{replies:list<ConversationMessage>,olderBefore:?string}|null */
    public function visibleReplyPage(int $organizationId, int $projectId, int $accessId, int $ticketId, ?int $before = null): ?array;

    public function hasVisibleTicketAsset(int $organizationId, int $projectId, int $accessId, int $ticketId, int $assetId): bool;

    /** Opens a request for the project on behalf of a portal grant; returns its id. */
    public function openRequest(int $organizationId, int $projectId, int $expectedAccountId, ?int $accessId, string $title, string $body): int;

    /**
     * Adds a reply to a request of the project. A client reply reopens a resolved request.
     * Returns false when the request does not belong to the project.
     */
    public function reply(int $organizationId, int $projectId, int $requestId, string $author, string $body, bool $fromClient, ?int $accessId = null): bool;
}
