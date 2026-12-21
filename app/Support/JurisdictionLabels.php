<?php

namespace App\Support;

/** Display labels for shipped jurisdiction data. Unknown or edited names stay verbatim. */
final class JurisdictionLabels
{
    public static function pack(string $name): string
    {
        return match ($name) {
            'SYSCOHADA (revised 2017)' => __('SYSCOHADA (revised 2017)'),
            'UEMOA (West African Economic and Monetary Union)' => __('UEMOA (West African Economic and Monetary Union)'),
            'Benin' => __('Benin'),
            'Senegal' => __('Senegal'),
            'Guinea-Bissau' => __('Guinea-Bissau'),
            'Guinea' => __('Guinea'),
            'Nigeria' => __('Nigeria'),
            'Liberia' => __('Liberia'),
            'The Gambia' => __('The Gambia'),
            default => $name,
        };
    }

    public static function rule(string $code, string $name): string
    {
        return match ([$code, $name]) {
            ['VAT_STANDARD', 'TVA (taux normal)'] => __('TVA (taux normal)'),
            ['VAT_RETURN', 'Déclaration de TVA'] => __('Déclaration de TVA'),
            default => $name,
        };
    }

    public static function source(?string $source): ?string
    {
        if ($source === 'To be verified by an accountant') {
            return __('To be verified by an accountant');
        }

        $suffix = ' — to be verified';
        if ($source !== null && str_ends_with($source, $suffix)) {
            return __(':title — to be verified', ['title' => substr($source, 0, -strlen($suffix))]);
        }

        return $source;
    }
}
