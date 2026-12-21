<?php

namespace App\Contracts\Delivery;

final readonly class ClientComment
{
    public function __construct(
        public int $id,
        public string $author,
        public string $body,
        /** ISO-8601 time. */
        public string $at,
        public bool $fromClient,
    ) {}
}
