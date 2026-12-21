<?php

namespace App\Contracts\Documents;

/** One saved revision of a studio document, as other modules may see it. */
final readonly class DocumentRevision
{
    public function __construct(
        public int $id,
        public int $documentId,
        public string $title,
        public int $revision,
    ) {}
}
