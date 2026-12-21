<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;

final class PublishingMediaSpace implements MediaSpaceProvider
{
    public function spacesFor(int $organizationId): array
    {
        return [
            new MediaSpaceDefinition(
                key: 'website',
                title: 'Website & CMS',
                module: 'publishing',
                classification: 'publishable',
                publicCapable: true,
                restrictedRoot: false,
                retentionDays: 3650,
                quotaBytes: 10_737_418_240,
                defaultFolders: ['Heroes & banners', 'Pages', 'Video', 'Downloads', 'Social sharing'],
            ),
        ];
    }
}
