<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;

final class CoreMediaSpaces implements MediaSpaceProvider
{
    public function spacesFor(int $organizationId): array
    {
        return [
            new MediaSpaceDefinition(
                key: 'shared',
                title: 'Shared Workspace',
                module: 'core',
                classification: 'internal',
                publicCapable: false,
                restrictedRoot: false,
                retentionDays: 1825,
                quotaBytes: 10_737_418_240,
                defaultFolders: ['General', 'Working drafts'],
            ),
        ];
    }
}
