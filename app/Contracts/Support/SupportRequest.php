<?php

namespace App\Contracts\Support;

/**
 * A client support request (ticket) and its replies.
 */
final readonly class SupportRequest
{
    /**
     * @param  'Open'|'In progress'|'Resolved'  $status
     * @param  list<ConversationMessage>  $replies  oldest first
     */
    public function __construct(
        public int $id,
        public int $projectId,
        public string $title,
        public string $body,
        public string $status,
        /** ISO-8601 time the request was opened. */
        public string $at,
        public ?int $ownerMemberId,
        public string $ownerName,
        public array $replies = [],
        public ?string $reference = null,
    ) {}
}
