<?php

namespace App\Contracts\Media;

/**
 * Declarative definition of a media space (library) owned by a module.
 */
final readonly class MediaSpaceDefinition
{
    /**
     * @param  'publishable'|'internal'|'restricted'|'client'  $classification
     * @param  list<string>  $defaultFolders
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $module,
        public string $classification = 'internal',
        public bool $publicCapable = false,
        public bool $restrictedRoot = false,
        public int $retentionDays = 1825,
        public int $quotaBytes = 5_368_709_120,
        public array $defaultFolders = [],
        public ?string $scopeType = null,
        public ?int $scopeId = null,
    ) {}
}
