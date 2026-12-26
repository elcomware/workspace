<?php

namespace Modules\Publishing\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

/**
 * Maps pages onto the website CMS records of the prototype ("entries"): one
 * record per page with an English and a French copy. Each language is the
 * page's route in the site's en-* / fr-* locale; the draft is that route's
 * newest revision, the live copy its published revision, and the history its
 * archived publications. Title and summary are the revision's title and
 * description; the rest of the copy lives in the revision's `fields`.
 */
final class CmsEntries
{
    /** Page kinds edited in the CMS, in list order. */
    public const KINDS = ['home', 'story', 'service', 'work', 'article'];

    public const LANGS = ['en', 'fr'];

    public const HISTORY_LIMIT = 8;

    public const IMAGES = ['kit', 'console', 'atelier', 'school', 'studio', 'identity', 'technology', 'environment'];

    public const SERVICES = ['identity', 'technology', 'environment', 'unsure'];

    public const CATEGORIES = ['identity', 'website', 'technology', 'environment'];

    public const PROMOTION_FIELDS = ['promotionAction' => 80, 'promotionHeadline' => 160, 'promotionDescription' => 160, 'promotionExample' => 160, 'promotionCaption' => 500];

    public const HERO_STYLES = ['film', 'cover', 'gallery', 'split'];

    /** The seeded public homepage is a "landing" page at the site root. */
    public static function kindOf(Page $page): ?string
    {
        if ($page->kind === 'landing' && $page->template === 'front') {
            return 'home';
        }

        return in_array($page->kind, self::KINDS, true) ? $page->kind : null;
    }

    public static function langOf(string $tag): ?string
    {
        $prefix = strtolower(explode('-', $tag)[0]);

        return in_array($prefix, self::LANGS, true) ? $prefix : null;
    }

    /**
     * Routes of a page by CMS language. Needs routes.locale loaded.
     *
     * @return array<string, PageRoute>
     */
    public static function routesByLang(Page $page): array
    {
        $routes = [];
        foreach ($page->routes as $route) {
            $lang = self::langOf($route->locale->tag);
            if ($lang !== null && ! isset($routes[$lang])) {
                $routes[$lang] = $route;
            }
        }

        return $routes;
    }

    /**
     * Prototype record for a page (routes.locale and routes.versions loaded), or null when it is not CMS content.
     *
     * @param  array<int, CarbonInterface>  $routeUpdated  Full-history timestamps when revisions were prefiltered.
     * @return array<string, mixed>|null
     */
    public static function entry(Page $page, array $routeUpdated = []): ?array
    {
        $kind = self::kindOf($page);
        if ($kind === null) {
            return null;
        }

        $routes = self::routesByLang($page);
        $latest = [];
        $live = [];
        $archived = [];
        $updated = $page->updated_at;
        foreach (self::LANGS as $lang) {
            /** @var Collection<int, PageVersion> $versions */
            $versions = isset($routes[$lang]) ? $routes[$lang]->versions->sortByDesc('revision')->values() : collect();
            $latest[$lang] = $versions->first();
            $live[$lang] = $versions->firstWhere('status', 'published');
            $archived[$lang] = $versions
                ->filter(fn (PageVersion $v): bool => $v->status === 'archived' && $v->published_at !== null)
                ->values();
            $historyUpdated = isset($routes[$lang]) ? ($routeUpdated[$routes[$lang]->id] ?? null) : null;
            if ($historyUpdated !== null) {
                if ($historyUpdated->greaterThan($updated)) {
                    $updated = $historyUpdated;
                }
            } else {
                foreach ($versions as $version) {
                    if ($version->updated_at->greaterThan($updated)) {
                        $updated = $version->updated_at;
                    }
                }
            }
        }

        $published = ($live['en'] ?? null) !== null || ($live['fr'] ?? null) !== null
            ? self::content($live['en'] ?? null, $live['fr'] ?? null)
            : null;
        $publishedAt = collect([$live['en'] ?? null, $live['fr'] ?? null])
            ->filter()
            ->map(fn (PageVersion $v): ?string => $v->published_at?->toIso8601String())
            ->filter()
            ->max();

        // Pair the archived publications of both languages by age (newest first).
        $history = [];
        $count = min(self::HISTORY_LIMIT, max($archived['en']->count(), $archived['fr']->count()));
        for ($i = 0; $i < $count; $i++) {
            $en = $archived['en']->get($i);
            $fr = $archived['fr']->get($i);
            $replacedBy = collect([$en, $fr])->filter()->map(fn (PageVersion $v): string => $v->updated_at->toIso8601String())->max();
            $history[] = ['at' => $replacedBy, 'content' => self::content($en, $fr)];
        }

        return [
            'id' => (string) $page->id,
            'kind' => $kind,
            'draft' => self::content($latest['en'] ?? null, $latest['fr'] ?? null),
            'published' => $published,
            'publishedAt' => $publishedAt,
            'history' => $history,
            'updated' => $updated->toIso8601String(),
        ];
    }

    /**
     * Prototype Content from the English and French revisions.
     *
     * @return array<string, mixed>
     */
    public static function content(?PageVersion $en, ?PageVersion $fr): array
    {
        $fields = ($en !== null ? $en->fields : null) ?? ($fr !== null ? $fr->fields : null) ?? [];
        $content = [
            'en' => self::copy($en),
            'fr' => self::copy($fr),
            'cover' => $fields['cover'] ?? null, 'og' => $fields['og'] ?? null, 'image' => in_array($fields['image'] ?? null, self::IMAGES, true) ? $fields['image'] : 'studio',
            'service' => in_array($fields['service'] ?? null, self::SERVICES, true) ? $fields['service'] : 'unsure',
            'price' => 0,
            'icon' => is_string($fields['icon'] ?? null) ? $fields['icon'] : 'layers',
        ];
        if (in_array($fields['category'] ?? null, self::CATEGORIES, true)) {
            $content['category'] = $fields['category'];
        }
        if (in_array($fields['heroStyle'] ?? null, self::HERO_STYLES, true)) {
            $content['heroStyle'] = $fields['heroStyle'];
        }
        if (is_int($fields['heroShade'] ?? null)) {
            $content['heroShade'] = $fields['heroShade'];
        }

        return $content;
    }

    /** @return array<string, string> */
    private static function copy(?PageVersion $version): array
    {
        $body = $version?->fields['body'] ?? '';

        $copy = [
            'title' => $version === null || $version->title === self::UNTITLED ? '' : $version->title,
            'summary' => $version !== null ? ($version->description ?? '') : '',
            'body' => is_string($body) ? $body : '',
        ];
        foreach (self::PROMOTION_FIELDS as $field => $limit) {
            $value = $version?->fields[$field] ?? null;
            if (is_string($value)) {
                $copy[$field] = $value;
            }
        }

        return $copy;
    }

    /** Stored title of a language whose copy is still empty (the column is required). */
    public const UNTITLED = "\u{2014}";

    /**
     * Revision fields shared by both languages plus the language's body.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function fields(array $content, string $lang): array
    {
        $fields = array_filter([
            'body' => (string) ($content[$lang]['body'] ?? ''),
            'cover' => $content['cover'] ?? null, 'og' => $content['og'] ?? null, 'image' => $content['image'] ?? 'studio',
            'icon' => $content['icon'] ?? 'layers',
            'service' => $content['service'] ?? 'unsure',
            'category' => $content['category'] ?? null,
            'heroStyle' => $content['heroStyle'] ?? null,
            'heroShade' => isset($content['heroShade']) ? (int) $content['heroShade'] : null,
        ], fn (mixed $value): bool => $value !== null);
        foreach (self::PROMOTION_FIELDS as $field => $limit) {
            if (array_key_exists($field, $content[$lang])) {
                $fields[$field] = trim((string) ($content[$lang][$field] ?? ''));
            }
        }

        return $fields;
    }
}
