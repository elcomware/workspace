<?php

namespace App\Contracts\Support;

/**
 * One message of a project conversation or a support request.
 */
final readonly class ConversationMessage
{
    public function __construct(
        public int $id,
        public string $author,
        public string $body,
        /** ISO-8601 time. */
        public string $at,
        public bool $fromClient,
        public bool $internal = false,
        /** @var list<array{asset:int,title:string,url:?string}> */
        public array $files = [], public ?int $memberId = null,
    ) {}
}
