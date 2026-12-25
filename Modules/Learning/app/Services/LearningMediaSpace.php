<?php

namespace Modules\Learning\Services;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;
use App\Contracts\Media\MediaSpaceSummary;

final class LearningMediaSpace implements MediaSpaceProvider
{
    public static function isPrivate(?MediaSpaceSummary $space): bool
    {
        return $space !== null && $space->key === 'learning' && $space->module === 'learning' && $space->visibility === 'private' && $space->classification === 'restricted' && $space->restrictedRoot;
    }

    public static function definition(): MediaSpaceDefinition
    {
        return new MediaSpaceDefinition(
            key: 'learning',
            title: 'Learning resources',
            module: 'learning',
            classification: 'restricted',
            publicCapable: false,
            restrictedRoot: true,
            defaultFolders: ['Course resources', 'Worksheets', 'Audio and video'],
        );
    }

    public function spacesFor(int $organizationId): array
    {
        return [self::definition()];
    }
}
