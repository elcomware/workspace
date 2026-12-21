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
    /** @return list<ConversationMessage> Client-visible project messages, oldest first. */
    public function conversation(int $organizationId, int $projectId): array;

    /** Posts to the project's client conversation, starting it when needed. */
    public function postMessage(int $organizationId, int $projectId, int $userId, string $body): void;

    /** @return list<SupportRequest> The project's requests, newest first. */
    public function requests(int $organizationId, int $projectId, ?int $accessId = null): array;

    /** Opens a request for the project on behalf of a portal grant; returns its id. */
    public function openRequest(int $organizationId, int $projectId, ?int $accessId, string $title, string $body): int;

    /**
     * Adds a reply to a request of the project. A client reply reopens a resolved request.
     * Returns false when the request does not belong to the project.
     */
    public function reply(int $organizationId, int $projectId, int $requestId, string $author, string $body, bool $fromClient, ?int $accessId = null): bool;
}
