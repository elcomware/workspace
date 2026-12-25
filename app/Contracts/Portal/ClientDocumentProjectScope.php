<?php

namespace App\Contracts\Portal;

/** Fresh eligible project scope constructed by Portal, never from URL/query input. */
final readonly class ClientDocumentProjectScope
{
    public function __construct(public int $organizationId, public int $projectId, public int $accountId, public string $url, public string $name) {}
}
