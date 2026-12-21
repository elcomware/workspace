<?php

namespace App\Contracts\Media;

/**
 * Implemented by modules that declare default media spaces (libraries) for
 * an organisation. Tagged as 'media.space_providers' in the container.
 */
interface MediaSpaceProvider
{
    /** @return list<MediaSpaceDefinition> */
    public function spacesFor(int $organizationId): array;
}
