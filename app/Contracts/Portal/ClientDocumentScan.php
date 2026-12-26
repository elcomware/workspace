<?php

namespace App\Contracts\Portal;

final readonly class ClientDocumentScan
{
    /** @param list<ClientDocumentEntry> $entries */
    public function __construct(public array $entries, public ?ClientDocumentCursor $scanBoundary = null) {}
}
