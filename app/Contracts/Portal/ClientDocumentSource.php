<?php

namespace App\Contracts\Portal;

use App\Models\User;

/** Each enabled module owns authorization and chronological metadata for its document kinds. */
interface ClientDocumentSource
{
    public const TAG = 'portal.document.sources';

    public const MAX_BATCH = 21;

    /**
     * @param  list<ClientDocumentProjectScope>  $projects  Fresh authorised scope from Portal.
     * @return list<ClientDocumentEntry> Descending by date, kind and id; strictly after the cursor.
     */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array;
}
