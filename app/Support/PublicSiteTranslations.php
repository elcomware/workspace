<?php

namespace App\Support;

/** Public interface uses the same canonical wording, not the full staff dictionary. */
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
        'Resource library',
        'Free tools & templates',
        'Start online or download a worksheet to use with your team. No account needed.',
        'Read the related article',
        'Take the questionnaire',
        'Design online',
        'Open the planner',
        'Check online',
        'From the studio journal',
        'Try a short exercise with your team, from testing a brand guide to planning a shared desk.',
        'Browse articles',
        'Central Library',
        'Reading club',
        'Saturday stories',
        'Ages 6 to 9',
        'Saturday at 10 am',
        'Workflow planner',
        'Map a task and find out where people have to wait.',
        'Launch readiness check',
        'List what still needs testing, training or sign-off.',
        'Letterhead designer',
        'Add your logo and print a letter or save it as a PDF.',
        'Free questionnaire',
        'Identity discovery',
        'Get a practical plan for making your organisation easier to recognise.',
        'Start the questionnaire',
        'Download guides and templates',
        'Explore all free resources',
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
