<?php

namespace App\Contracts\Publishing;

/** A page or article that campaigns can promote. */
final readonly class ContentItem
{
    /**
     * @param  array<string, string>  $localizedTitles
     * @param  array<string, string>  $localizedSummaries
     * @param  array<string, string>  $localizedImageKeys  Published image slot keys only.
     * @param  array<string, string>  $localizedBodies
     */
    public function __construct(
        public int $id,
        /** Page kind, e.g. "article" or "landing". */
        public string $kind,
        /** Title of the latest version, or the internal name. */
        public string $title,
        public bool $published,
        /** ISO-8601 timestamp of the latest change. */
        public string $updatedAt,
        /** Public path of the published version, when there is one. */
        public ?string $publicPath,
        public array $localizedTitles = [],
        public array $localizedSummaries = [],
        public array $localizedBodies = [],
        public array $localizedImageKeys = [],
    ) {}

    public function titleFor(string $lang = 'en'): string
    {
        return $this->pickLocalized($this->localizedTitles, $lang, $this->title);
    }

    public function summaryFor(string $lang = 'en'): string
    {
        return $this->pickLocalized($this->localizedSummaries, $lang, '');
    }

    public function bodyFor(string $lang = 'en'): string
    {
        return $this->pickLocalized($this->localizedBodies, $lang, '');
    }

    public function publishedImageKeyFor(string $lang = 'en'): ?string
    {
        if (! $this->published) {
            return null;
        }
        $key = $this->pickLocalized($this->localizedImageKeys, $lang, '');

        return $key !== '' ? $key : null;
    }

    /** @param array<string, string> $map */
    private function pickLocalized(array $map, string $lang, string $fallback): string
    {
        $key = strtolower(explode('-', $lang)[0]);
        if (isset($map[$key]) && trim($map[$key]) !== '') {
            return $map[$key];
        }
        if (isset($map['en']) && trim($map['en']) !== '') {
            return $map['en'];
        }
        foreach ($map as $value) {
            if (trim($value) !== '') {
                return $value;
            }
        }

        return $fallback;
    }
}
