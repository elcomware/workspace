<?php

namespace App\Contracts\Media;

/** A stored file as other modules see it: never the storage location itself. */
final readonly class MediaAsset
{
    public function __construct(
        public int $id,
        public string $name,
        public string $mediaType,
        public int $bytes,
        public string $scanStatus,
        public ?string $publicUrl = null,
    ) {}

    /** @return array{id: int, name: string, media_type: string, bytes: int, scan_status: string, public_url: string|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'media_type' => $this->mediaType,
            'bytes' => $this->bytes,
            'scan_status' => $this->scanStatus,
            'public_url' => $this->publicUrl,
        ];
    }
}
