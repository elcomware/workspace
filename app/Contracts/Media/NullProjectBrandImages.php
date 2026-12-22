<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use Symfony\Component\HttpFoundation\Response;

final class NullProjectBrandImages implements ProjectBrandImages
{
    public function choices(Membership $actor, int $projectId, string $slot): array
    {
        return [];
    }

    public function selectable(Membership $actor, int $projectId, string $slot, int $versionId): bool
    {
        return false;
    }

    public function available(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): bool
    {
        return false;
    }

    public function response(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): ?Response
    {
        return null;
    }
}
