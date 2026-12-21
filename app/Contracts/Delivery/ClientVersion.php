<?php

namespace App\Contracts\Delivery;

/**
 * A deliverable version shared with the client, with the review thread.
 */
final readonly class ClientVersion
{
    /**
     * @param  'Pending'|'Approved'|'Changes requested'  $status
     * @param  list<ClientComment>  $comments  oldest first
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $url,
        public string $description,
        /** ISO-8601 time the version was created. */
        public string $created,
        public string $status,
        public array $comments = [],
    ) {}
}
