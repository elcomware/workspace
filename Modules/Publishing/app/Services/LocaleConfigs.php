<?php

namespace Modules\Publishing\Services;

use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

/**
 * Converts locale rows to the locale builder's configuration objects (the
 * prototype's LocaleConfig, with `fallback` holding the fallback locale's id
 * instead of a fixed source language) and validates edited configurations.
 */
final class LocaleConfigs
{
    public const SEPARATORS = ['', '.', ',', ' ', "\u{00a0}", "\u{202f}", '’', "'", '٫', '٬'];

    /**
     * The published locale list of a site: every locale attached to it, default first.
     *
     * @return list<array<string, mixed>>
     */
    public function published(Site $site): array
    {
        $links = SiteLocale::query()
            ->where('organization_id', $site->organization_id)
            ->where('site_id', $site->id)
            ->pluck('enabled', 'locale_id');

        return array_values(Locale::query()
            ->where('organization_id', $site->organization_id)
            ->whereIn('id', $links->keys())
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$site->default_locale_id])
            ->orderBy('id')
            ->get()
            ->map(fn (Locale $locale): array => $this->fromRow($locale, (bool) $links[$locale->id]))
            ->all());
    }

    /** @return array<string, mixed> */
    public function fromRow(Locale $locale, bool $enabled): array
    {
        /** @var array<string, mixed> $row */
        $row = $locale->getAttributes();
        $dictionary = json_decode(is_string($row['dictionary'] ?? null) ? $row['dictionary'] : '{}', true);

        return [
            'id' => (string) $locale->id,
            'tag' => $locale->tag,
            'label' => (string) ($row['label'] ?? '') !== '' ? (string) $row['label'] : $locale->tag,
            'fallback' => $locale->fallback_id === null ? '' : (string) $locale->fallback_id,
            'enabled' => $enabled,
            'dir' => $locale->direction === 'rtl' ? 'rtl' : 'ltr',
            'numbering' => (string) ($row['numbering_system'] ?? 'latn'),
            'grouping' => (bool) ($row['grouping'] ?? true),
            'decimal' => $locale->decimal_mark,
            'group' => $locale->group_mark,
            'minimum' => (int) ($row['min_fraction_digits'] ?? 0),
            'maximum' => $locale->precision_digits,
            'percent' => (int) ($row['percent_digits'] ?? 1),
            'currency' => $locale->currency,
            'currencyDisplay' => (string) ($row['currency_display'] ?? 'symbol'),
            'rate' => (float) ($row['currency_rate'] ?? 1),
            'currencyDigits' => (int) ($row['currency_digits'] ?? 0),
            'dateStyle' => (string) ($row['date_style'] ?? 'long'),
            'hourCycle' => (string) ($row['hour_cycle'] ?? 'h23'),
            'calendar' => (string) ($row['calendar'] ?? 'gregory'),
            'zone' => $locale->timezone,
            'firstDay' => (int) ($row['first_day'] ?? 1),
            'dictionary' => is_array($dictionary) && $dictionary !== [] ? $dictionary : (object) [],
        ];
    }

    /**
     * Column values for a validated configuration (fallback excluded).
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    public function toColumns(array $c): array
    {
        $patterns = ['short' => 'd/m/Y', 'medium' => 'd M Y', 'long' => 'j F Y', 'full' => 'l j F Y'];

        return [
            'tag' => $c['tag'],
            'label' => $c['label'],
            'direction' => $c['dir'],
            'numbering_system' => $c['numbering'],
            'grouping' => $c['grouping'],
            'decimal_mark' => $c['decimal'],
            'group_mark' => $c['group'],
            'min_fraction_digits' => $c['minimum'],
            'precision_digits' => $c['maximum'],
            'percent_digits' => $c['percent'],
            'currency' => $c['currency'],
            'currency_display' => $c['currencyDisplay'],
            'currency_rate' => $c['rate'],
            'currency_digits' => $c['currencyDigits'],
            'date_style' => $c['dateStyle'],
            'date_pattern' => $patterns[$c['dateStyle']],
            'hour_cycle' => $c['hourCycle'],
            'calendar' => $c['calendar'],
            'timezone' => $c['zone'],
            'first_day' => $c['firstDay'],
            'dictionary' => json_encode($c['dictionary'] === [] ? (object) [] : $c['dictionary'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Server half of the prototype's localeIssue(): returns '' when valid.
     *
     * @param  array<string, mixed>  $c
     */
    public function issue(array $c): string
    {
        $whole = fn (mixed $n, int $max = 8): bool => is_int($n) && $n >= 0 && $n <= $max;
        if (! is_string($c['id'] ?? null) || preg_match('/^(\d+|new-[a-z0-9-]{2,50})$/', $c['id']) !== 1) {
            return 'Choose a locale tag such as pt-BR.';
        }
        $label = $c['label'] ?? null;
        if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 60) {
            return 'Give the language a short display name.';
        }
        if (! is_bool($c['enabled'] ?? null) || ! in_array($c['dir'] ?? null, ['ltr', 'rtl'], true) || ! is_string($c['fallback'] ?? null)) {
            return 'Choose the text direction and source language.';
        }
        if (! is_string($c['tag'] ?? null) || preg_match('/^[a-zA-Z]{2,8}(-[a-zA-Z0-9]{1,8})*$/', $c['tag']) !== 1 || strlen($c['tag']) > 35) {
            return 'Use a locale tag such as pt-BR.';
        }
        foreach (['numbering' => 16, 'calendar' => 32, 'zone' => 64] as $key => $max) {
            if (! is_string($c[$key] ?? null) || $c[$key] === '' || strlen($c[$key]) > $max || preg_match('#^[A-Za-z0-9_+/-]+$#', $c[$key]) !== 1) {
                return 'Check the calendar, time zone and numeral system.';
            }
        }
        if (! in_array($c['zone'], [...\DateTimeZone::listIdentifiers(), 'UTC'], true)) {
            return 'Choose a valid time zone, numeral system and calendar.';
        }
        if (! in_array($c['decimal'] ?? null, self::SEPARATORS, true) || ! in_array($c['group'] ?? null, self::SEPARATORS, true) || ! is_bool($c['grouping'] ?? null)) {
            return 'Use recognised decimal and thousands separators.';
        }
        if ($c['grouping'] && $c['decimal'] !== '' && $c['decimal'] === $c['group']) {
            return 'The decimal and grouping separators must differ.';
        }
        if (! $whole($c['minimum'] ?? null) || ! $whole($c['maximum'] ?? null) || $c['minimum'] > $c['maximum'] || ! $whole($c['percent'] ?? null) || ! $whole($c['currencyDigits'] ?? null)) {
            return 'Choose 0 to 8 fractional digits. The minimum cannot exceed the maximum.';
        }
        if (! is_string($c['currency'] ?? null) || preg_match('/^[A-Z]{3}$/', $c['currency']) !== 1 || ! in_array($c['currencyDisplay'] ?? null, ['symbol', 'code', 'name', 'narrowSymbol'], true)) {
            return 'Use a three-letter currency code.';
        }
        $rate = $c['rate'] ?? null;
        if (! is_int($rate) && ! is_float($rate) || $rate <= 0 || $rate > 1e12 || ($c['currency'] === 'XOF' && (float) $rate !== 1.0)) {
            return 'Enter a positive display rate per 1 XOF. XOF itself always uses 1.';
        }
        if (! in_array($c['dateStyle'] ?? null, ['short', 'medium', 'long', 'full'], true) || ! in_array($c['hourCycle'] ?? null, ['h12', 'h23'], true) || ! $whole($c['firstDay'] ?? null, 7) || $c['firstDay'] < 1) {
            return 'Choose a date format, clock and first day of the week.';
        }
        $dictionary = $c['dictionary'] ?? null;
        if (! is_array($dictionary)) {
            return 'Check each translation. A phrase may contain up to 6,000 characters.';
        }
        foreach ($dictionary as $key => $value) {
            if (! is_string($key) || trim($key) === '' || in_array($key, ['__proto__', 'constructor', 'prototype'], true) || mb_strlen($key) > 6000 || ! is_string($value) || mb_strlen($value) > 6000) {
                return 'Check each translation. A phrase may contain up to 6,000 characters.';
            }
        }

        return '';
    }
}
