<?php

namespace App\Support;

/** Bounded canonical public page paths; never accepts visitor-supplied URL metadata. */
final class PublicSiteRoutes
{
    /** Editorial records that have their own detail page. */
    public const DETAILS = [
        'services' => ['identity', 'technology', 'environment'],
        'work' => ['school', 'library', 'ngo', 'reception'],
        'insights' => ['brand-guide', 'handoffs', 'shared-desk'],
    ];

    /** Paths rendered by the editorial interior page. */
    public const INTERIOR = ['services', 'work', 'insights', 'about', 'sectors', 'privacy'];

    /** Paths that render a dedicated tool page. */
    public const TOOLS = [
        'concepts' => 'site/concepts', 'concepts/studio' => 'site/concepts', 'concepts/work' => 'site/concepts', 'concepts/institution' => 'site/concepts',
        'work/workspace-editor' => 'site/workspace-case',
        'pricing' => 'site/pricing',
        'products' => 'site/products',
        'resources' => 'site/resources',
        'discover' => 'site/discover',
        'develop' => 'site/stage',
        'deploy' => 'site/stage',
        'letterhead' => 'site/letterhead',
        'cv' => 'site/cv',
        'contact' => 'site/contact',
        'careers' => 'site/careers',
        'page' => 'site/studio-page',
    ];

    /** @return list<string> */
    public static function knownBriefSources(): array
    {
        $paths = ['home', ...self::INTERIOR, ...array_diff(array_keys(self::TOOLS), ['page'])];
        foreach (self::DETAILS as $section => $slugs) {
            foreach ($slugs as $slug) {
                $paths[] = $section.'/'.$slug;
            }
        }

        return $paths;
    }

    public static function knownBriefSource(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 64 && in_array($value, self::knownBriefSources(), true) ? $value : null;
    }

    /** A visitor hint is not trusted until the public Catalogue confirms it. */
    public static function candidateBriefSource(mixed $value): ?string
    {
        return is_string($value) ? self::knownBriefSource($value) ?? (self::offerAlias($value) !== null ? $value : null) : null;
    }

    public static function offerAlias(mixed $value): ?string
    {
        if (! is_string($value) || ! str_starts_with($value, 'offers/')) {
            return null;
        }
        $id = substr($value, strlen('offers/'));

        return PublicOfferRoute::validId($id) ? $id : null;
    }
}
