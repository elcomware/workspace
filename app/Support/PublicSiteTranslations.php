<?php

namespace App\Support;

/** Public navigation uses the same canonical wording, not the full staff dictionary. */
final class PublicSiteTranslations
{
    private const KEYS = [
        'Language',
        'Contact',
        'Careers',
        'Dark theme',
        'Skip to content',
        'Elcomware home',
        'Main menu',
        'Mobile navigation',
        'Quick links',
        'Menu',
        'Built for how you work',
    ];

    /** @return array<string, string> */
    public static function forLocale(string $locale): array
    {
        return array_intersect_key(WorkspaceTranslations::forLocale($locale), array_fill_keys(self::KEYS, true));
    }

    public static function version(string $locale): string
    {
        return 'public-site-ui:'.$locale.':'.WorkspaceTranslations::version($locale);
    }
}
