<?php

namespace App\Contracts\Media;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedWebsiteDocuments::class)]
interface PublishedWebsiteDocuments
{
    /** @return list<array{versionId: int, name: string, title: string, bytes: int}> */
    public function choices(User $actor, int $organizationId): array;

    public function read(User $actor, int $organizationId, int $versionId): ?PublishedWebsiteDocument;
}
