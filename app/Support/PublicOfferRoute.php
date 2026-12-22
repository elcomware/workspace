<?php

namespace App\Support;

use App\Contracts\Publishing\PublishedEntry;

/** Keep public detail pages, discovery and acquisition tied to the same exact Catalogue aliases. */
final class PublicOfferRoute
{
    public static function validId(string $id): bool
    {
        return preg_match('/^[a-zA-Z0-9-]{1,48}$/D', $id) === 1;
    }

    /** @param list<PublishedEntry> $entries
     * @return array<string, PublishedEntry>
     */
    private static function eligible(array $entries): array
    {
        $unique = [];
        foreach ($entries as $entry) {
            if ($entry->kind !== 'offer' || ! self::validId($entry->id)) {
                continue;
            }
            // Prefix preserves exact numeric aliases as string keys, avoiding PHP numeric key coercion.
            $key = ':'.$entry->id;
            if (array_key_exists($key, $unique)) {
                $unique[$key] = null;
            } else {
                $unique[$key] = ($entry->catalogueId() ?? 0) > 0 ? $entry : null;
            }
        }

        return array_filter($unique, static fn (?PublishedEntry $entry): bool => $entry !== null);
    }

    /** @param list<PublishedEntry> $entries */
    public static function find(array $entries, string $id): ?PublishedEntry
    {
        return self::eligible($entries)[':'.$id] ?? null;
    }

    /** @param list<PublishedEntry> $entries
     * @return list<PublishedEntry>
     */
    public static function published(array $entries): array
    {
        return array_values(self::eligible($entries));
    }

    /** @return list<string> */
    public static function languages(PublishedEntry $entry): array
    {
        return array_values(array_filter(PublicSiteSeo::LANGUAGES, static function (string $language) use ($entry): bool {
            $copy = $entry->published[$language] ?? null;

            return is_array($copy) && is_string($copy['title'] ?? null) && trim($copy['title']) !== '';
        }));
    }
}
