<?php

namespace App\Contracts\Media;

/**
 * Read-only summary of a provisioned media space (library).
 */
final readonly class MediaSpaceSummary
{
    public function __construct(
        public int $id,
        public string $key,
        public string $title,
        public string $module,
        public string $classification,
        public string $visibility,
        public bool $restrictedRoot,
        public int $retentionDays,
        public int $quotaBytes,
        public ?string $scopeType = null,
        public ?int $scopeId = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'title' => $this->title,
            'module' => $this->module,
            'classification' => $this->classification,
            'visibility' => $this->visibility,
            'restricted_root' => $this->restrictedRoot,
            'retention_days' => $this->retentionDays,
            'quota_bytes' => $this->quotaBytes,
            'scope_type' => $this->scopeType,
            'scope_id' => $this->scopeId,
        ];
    }
}
