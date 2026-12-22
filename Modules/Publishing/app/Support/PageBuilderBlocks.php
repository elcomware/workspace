<?php

namespace Modules\Publishing\Support;

use Modules\Publishing\Models\ContentBlock;

/**
 * Maps the page builder's sections (prototype `PageBlock`) onto content
 * blocks and back.
 *
 * One section is one content block in every locale route of the page:
 * - kind: `text`, `feature`, `callout` or `download` for custom sections; a
 *   built-in template section keeps its stable template id as kind (`hero`,
 *   `band`, `story`, `intro`, …) and repeats it in `settings.section`.
 * - settings (identical in every locale): key (matches the section across
 *   locales), section, hidden, icon, image, href, pattern, tone, flipped,
 *   optional verified offerCode (callouts only), spacing (compact|normal|spacious), align (start|center), anchor (a
 *   lower-case slug that becomes the section's `id`).
 * - body (per locale): marker, heading, text, action, alt. Empty fields are
 *   left out, so a public renderer falls back to its template wording.
 */
final class PageBuilderBlocks
{
    public const CUSTOM_KINDS = ['text', 'feature', 'callout', 'download'];

    public const SPACINGS = ['compact', 'normal', 'spacious'];

    public const ALIGNMENTS = ['start', 'center'];

    public const COPY_FIELDS = ['marker', 'title', 'text', 'action', 'alt'];

    /** Builder language ('en' / 'fr') of a locale tag, null for other locales (ar). */
    public static function language(string $tag): ?string
    {
        $base = strtolower(explode('-', $tag)[0]);

        return in_array($base, ['en', 'fr'], true) ? $base : null;
    }

    /** Prototype template id of a page's template column ('custom' for builder pages). */
    public static function templateId(string $template): string
    {
        return match ($template) {
            'front', 'home', 'landing' => 'home',
            default => $template,
        };
    }

    public static function key(ContentBlock $block, int $position): string
    {
        $settings = (array) $block->settings;
        $key = $settings['key'] ?? $settings['section'] ?? null;

        return is_string($key) && $key !== '' ? $key : ($block->kind === 'hero' ? 'hero' : 'block-'.$position);
    }

    /** @return array<string, mixed> */
    public static function toClient(ContentBlock $block, string $key, ?ContentBlock $french): array
    {
        $settings = (array) $block->settings;
        $section = $settings['section'] ?? null;
        $builtIn = ! in_array($block->kind, self::CUSTOM_KINDS, true);

        return [
            'id' => $key,
            'kind' => $builtIn ? 'built-in' : $block->kind,
            'section' => $builtIn ? (is_string($section) ? $section : $block->kind) : null,
            'visible' => ! (bool) ($settings['hidden'] ?? false),
            'en' => self::copy((array) $block->body),
            'fr' => self::copy($french === null ? [] : (array) $french->body),
            'icon' => (string) ($settings['icon'] ?? ''),
            'media' => $settings['media'] ?? [], 'image' => (string) ($settings['image'] ?? ''),
            'href' => (string) ($settings['href'] ?? ''),
            'pattern' => (string) ($settings['pattern'] ?? 'none'),
            'tone' => (string) ($settings['tone'] ?? 'paper'),
            'flipped' => (bool) ($settings['flipped'] ?? false),
            'spacing' => in_array($settings['spacing'] ?? null, self::SPACINGS, true) ? $settings['spacing'] : 'normal',
            'align' => in_array($settings['align'] ?? null, self::ALIGNMENTS, true) ? $settings['align'] : 'start',
            'anchor' => (string) ($settings['anchor'] ?? ''),
            // Keep this optional client field last, matching the editor's
            // append order without changing existing local draft snapshots.
            ...(is_string($settings['offerCode'] ?? null) && $settings['offerCode'] !== '' ? ['offerCode' => $settings['offerCode']] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, string>
     */
    public static function copy(array $body): array
    {
        return [
            'marker' => (string) ($body['marker'] ?? $body['eyebrow'] ?? ''),
            'title' => (string) ($body['heading'] ?? ''),
            'text' => (string) ($body['text'] ?? $body['lead'] ?? ''),
            'action' => (string) ($body['action'] ?? ''),
            'alt' => (string) ($body['alt'] ?? ''),
        ];
    }

    /**
     * Content blocks for one locale route, in order.
     *
     * @param  list<array<string, mixed>>  $sections  validated builder sections
     * @param  string|null  $language  'en', 'fr', or null to keep $kept bodies (other locales)
     * @param  array<string, array<string, mixed>>  $kept  existing bodies of this route by section key
     * @return list<array{kind: string, settings: array<string, mixed>, body: array<string, mixed>}>
     */
    public static function toBlocks(array $sections, ?string $language, array $kept = []): array
    {
        $blocks = [];
        foreach ($sections as $section) {
            $key = (string) $section['id'];
            $builtIn = $section['kind'] === 'built-in';
            $name = $builtIn ? (string) $section['section'] : (string) $section['kind'];

            $settings = array_filter([
                'key' => $key,
                'section' => $builtIn ? $name : null,
                'hidden' => ! (bool) $section['visible'],
                'icon' => (string) ($section['icon'] ?? ''),
                'media' => $section['media'] ?? [], 'image' => (string) ($section['image'] ?? ''),
                'href' => trim((string) ($section['href'] ?? '')),
                'offerCode' => $name === 'callout' && is_string($section['offerCode'] ?? null) ? $section['offerCode'] : null,
                'pattern' => (string) ($section['pattern'] ?? 'none'),
                'tone' => (string) ($section['tone'] ?? 'paper'),
                'flipped' => (bool) ($section['flipped'] ?? false),
                'spacing' => in_array($section['spacing'] ?? null, self::SPACINGS, true) && $section['spacing'] !== 'normal' ? $section['spacing'] : null,
                'align' => ($section['align'] ?? null) === 'center' ? 'center' : null,
                'anchor' => trim((string) ($section['anchor'] ?? '')),
            ], fn (mixed $value): bool => $value !== null && $value !== '');

            if ($language === null) {
                $body = $kept[$key] ?? [];
            } else {
                /** @var array<string, mixed> $copy */
                $copy = (array) ($section[$language] ?? []);
                $body = [];
                foreach (self::COPY_FIELDS as $field) {
                    $value = trim((string) ($copy[$field] ?? ''));
                    if ($value !== '') {
                        $body[$field === 'title' ? 'heading' : $field] = $value;
                    }
                }
            }

            $blocks[] = ['kind' => $name, 'settings' => $settings, 'body' => $body];
        }

        return $blocks;
    }
}
