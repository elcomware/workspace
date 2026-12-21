<?php

namespace App\Contracts\Documents;

/**
 * One saved version of a document.
 */
final readonly class SavedVersion
{
    public function __construct(
        public int $id,
        public int $documentId,
        public string $title,
        public string $kind,
        public int $revision,
        /** draft, review, final or archived */
        public string $status,
    ) {}
}
