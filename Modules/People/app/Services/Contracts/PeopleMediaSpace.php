<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;

final class PeopleMediaSpace implements MediaSpaceProvider
{
    public function spacesFor(int $organizationId): array
    {
        return [
            new MediaSpaceDefinition(
                key: 'people',
                title: 'Personnel & HR',
                module: 'people',
                classification: 'restricted',
                publicCapable: false,
                restrictedRoot: true,
                retentionDays: 2555,
                quotaBytes: 5_368_709_120,
                defaultFolders: ['Contracts', 'Onboarding', 'Policies'],
            ),
        ];
    }
}
