<?php

namespace Modules\Marketing\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;

final class BrandMediaSpace implements MediaSpaceProvider
{
    public function spacesFor(int $organizationId): array
    {
        return [
            new MediaSpaceDefinition(
                key: 'brand',
                title: 'Brand & Guidelines',
                module: 'marketing',
                classification: 'publishable',
                publicCapable: true,
                restrictedRoot: false,
                retentionDays: 3650,
                quotaBytes: 5_368_709_120,
                defaultFolders: ['Logos', 'Marks & app icons', 'Favicons', 'Desktop & tray icons', 'Social & banners', 'Stationery & letterhead', 'Email signatures', 'Guidelines'],
            ),
        ];
    }
}
