<?php

namespace App\Support;

use App\Contracts\Publishing\PublishedEntry;

/** Social preview uses the exact public projection, never a draft/private media reference. */
final class PublicSiteSocialImage
{
    public static function url(?PublishedEntry $entry = null, string $language = 'en'): ?string
    {
        $localized = $entry?->socialMediaByLanguage() ?? [];
        $media = $localized === [] ? ($entry->published ?? []) : ($localized[$language] ?? []);
        foreach (['og', 'cover', 'default'] as $field) {
            $candidate = $field === 'default'
                ? (PublicSiteSlots::all()['og.default']->url ?? null)
                : ($media[$field]['url'] ?? null);
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }
            if (str_starts_with($candidate, '/') && ! str_starts_with($candidate, '//')) {
                $origin = PublicSiteSeo::origin();
                if ($origin !== null) {
                    return $origin.$candidate;
                }
            } elseif (filter_var($candidate, FILTER_VALIDATE_URL) !== false && in_array(parse_url($candidate, PHP_URL_SCHEME), ['http', 'https'], true)) {
                return $candidate;
            }
        }

        return null;
    }
}
