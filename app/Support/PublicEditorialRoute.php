<?php

namespace App\Support;

use App\Contracts\Publishing\PublishedEntry;

/** Canonical marketing paths from actual published editorial routes. */
final class PublicEditorialRoute
{
    private const SECTIONS = ['service' => 'services', 'work' => 'work', 'article' => 'insights'];

    public static function path(string $kind, string $stored): ?string
    {
        $section = self::SECTIONS[$kind] ?? null;
        if ($section === null || preg_match('~^/?([a-z]+)/([A-Za-z0-9_-]{1,120})/?$~D', $stored, $match) !== 1) {
            return null;
        }
        if ($match[1] !== $section && ! ($kind === 'article' && in_array($match[1], ['journal', 'articles'], true))) {
            return null;
        }
        $path = $section.'/'.$match[2];

        return isset(PublicSiteRoutes::TOOLS[$path]) ? null : $path;
    }

    public static function recognizes(string $section, ?string $slug): bool
    {
        return in_array($section, [...array_values(self::SECTIONS), 'journal', 'articles'], true)
            && is_string($slug) && preg_match('~^[A-Za-z0-9_-]{1,120}$~D', $slug) === 1;
    }

    /** @return array<string, string> */
    public static function paths(PublishedEntry $entry): array
    {
        $section = self::SECTIONS[$entry->kind] ?? null;
        if ($section === null) {
            return [];
        }

        $paths = [];
        foreach (PublicSiteSeo::LANGUAGES as $language) {
            $title = $entry->published[$language]['title'] ?? null;
            if (! is_string($title) || trim($title) === '') {
                continue;
            }
            // The older contract did not carry paths. Only its explicitly
            // registered legacy details have a deterministic canonical URL.
            $candidate = $entry->paths === null
                ? (in_array($entry->id, PublicSiteRoutes::DETAILS[$section], true) ? $section.'/'.$entry->id : null)
                : ($entry->paths[$language] ?? null);
            if (is_string($candidate) && ($path = self::path($entry->kind, $candidate)) !== null) {
                $paths[$language] = $path;
            }
        }

        return $paths;
    }

    /**
     * @param  list<PublishedEntry>  $entries
     * @return array<string,array<string,PublishedEntry|null>>
     */
    public static function index(array $entries): array
    {
        $index = [];
        foreach ($entries as $entry) {
            foreach (self::paths($entry) as $language => $path) {
                $index[$language][$path] = array_key_exists($path, $index[$language] ?? []) ? null : $entry;
            }
        }

        return $index;
    }

    /** @param array<string,array<string,PublishedEntry|null>> $index */
    public static function find(array $index, string $language, string $canonical): ?PublishedEntry
    {
        return $index[$language][$canonical] ?? null;
    }

    /**
     * @param  array<string,array<string,PublishedEntry|null>>  $index
     * @return array<string,string>
     */
    public static function availablePaths(PublishedEntry $entry, array $index): array
    {
        return array_filter(self::paths($entry), static fn (string $path, string $language): bool => self::find($index, $language, $path) === $entry, ARRAY_FILTER_USE_BOTH);
    }
}
