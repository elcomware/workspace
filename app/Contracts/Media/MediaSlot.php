<?php

namespace App\Contracts\Media;

/**
 * A stable media key (brand.logo.horizontal, site.image.studio, …) resolved to
 * the public URL of the library item an editor assigned to it. Plain values only.
 */
final readonly class MediaSlot
{
    /**
     * @param  array<int, string>  $variants  width in pixels => public URL, smallest first
     * @param  list<array{url: string, type: string}>  $sources  alternative encodings (video webm, …)
     */
    public function __construct(
        public string $key,
        public string $url,
        public string $type = '',
        public ?int $width = null,
        public ?int $height = null,
        public array $variants = [],
        public ?string $srcset = null,
        public ?string $preview = null,
        public ?string $poster = null,
        public array $sources = [],
        public ?string $name = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'url' => $this->url,
            'type' => $this->type,
            'width' => $this->width,
            'height' => $this->height,
            'variants' => $this->variants,
            'srcset' => $this->srcset,
            'preview' => $this->preview,
            'poster' => $this->poster,
            'sources' => $this->sources,
            'name' => $this->name,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        /** @var array<int, string> $variants */
        $variants = is_array($data['variants'] ?? null) ? $data['variants'] : [];
        /** @var list<array{url: string, type: string}> $sources */
        $sources = is_array($data['sources'] ?? null) ? $data['sources'] : [];

        return new self(
            key: (string) ($data['key'] ?? ''),
            url: (string) ($data['url'] ?? ''),
            type: (string) ($data['type'] ?? ''),
            width: isset($data['width']) ? (int) $data['width'] : null,
            height: isset($data['height']) ? (int) $data['height'] : null,
            variants: $variants,
            srcset: isset($data['srcset']) ? (string) $data['srcset'] : null,
            preview: isset($data['preview']) ? (string) $data['preview'] : null,
            poster: isset($data['poster']) ? (string) $data['poster'] : null,
            sources: $sources,
            name: isset($data['name']) ? (string) $data['name'] : null,
        );
    }
}
