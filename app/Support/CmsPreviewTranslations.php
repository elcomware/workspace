<?php

namespace App\Support;

/** Only preview chrome needs both target languages; staff controls use the account locale. */
final class CmsPreviewTranslations
{
    private const KEYS = [
        'Studio journal',
        'Untitled',
        'Before we begin',
        'What you receive',
        'After handover',
        'Full list of inclusions',
        'Indicative starting price',
    ];

    /** @return array<string, array<string, string>> */
    public static function both(): array
    {
        $keys = array_fill_keys(self::KEYS, true);

        return [
            'en' => array_intersect_key(WorkspaceTranslations::forLocale('en'), $keys),
            'fr' => array_intersect_key(WorkspaceTranslations::forLocale('fr'), $keys),
        ];
    }
}
