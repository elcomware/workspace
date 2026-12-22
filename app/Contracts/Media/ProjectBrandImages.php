<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use Illuminate\Container\Attributes\Bind;
use Symfony\Component\HttpFoundation\Response;

#[Bind(NullProjectBrandImages::class)]
interface ProjectBrandImages
{
    /** @return list<array{versionId: int, title: string}> */
    public function choices(Membership $actor, int $projectId, string $slot): array;

    public function selectable(Membership $actor, int $projectId, string $slot, int $versionId): bool;

    public function available(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): bool;

    public function response(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): ?Response;
}
