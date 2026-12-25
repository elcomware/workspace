<?php

namespace App\Contracts\Portal;

use App\Models\User;

/** A source needing additional proof may stop scanning before it exhausts all candidates. */
interface ScannedClientDocumentSource extends ClientDocumentSource
{
    /** @param list<ClientDocumentProjectScope> $projects */
    public function scan(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): ClientDocumentScan;
}
