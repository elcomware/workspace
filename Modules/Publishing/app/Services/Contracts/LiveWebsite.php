<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedHomeLocale;
use App\Contracts\Publishing\PublishedMenuIcons;
use App\Contracts\Publishing\PublishedPage;
use App\Contracts\Publishing\PublishedWebsite;
use App\Support\PublicEditorialRoute;
use App\Support\PublicSiteSeo;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Services\PublicImageProjection;
use Modules\Publishing\Support\PageBuilderBlocks;

final class LiveWebsite implements PublishedMenuIcons, PublishedWebsite
{
    public function __construct(private readonly PublicImageProjection $images) {}

    private const SEO_ENABLED_SQL = 'exists (select 1 from site_locales where site_locales.site_id = page_routes.site_id and site_locales.locale_id = page_routes.locale_id and site_locales.organization_id = page_routes.organization_id and site_locales.enabled) as seo_enabled';

    public function forSite(int $organizationId): array
    {
        $siteId = Site::where('organization_id', $organizationId)->orderBy('id')->value('id');
        if (! $siteId) {
            return [];
        }

        $icons = [];
        $menus = Menu::where('site_id', $siteId)->select('id');
        $items = MenuItem::where('organization_id', $organizationId)->whereIn('menu_id', $menus)
            ->whereNotNull('icon_media')->where('hidden', false)->get(['key', 'icon_media']);
        $publishedImages = $this->images->resolve($organizationId, array_values($items->map(fn (MenuItem $item) => $item->getAttribute('icon_media'))->all()));
        foreach ($items as $item) {
            $media = $this->images->reference($item->getAttribute('icon_media'), $publishedImages);
            if ($item->key && $media !== null) {
                $icons[$item->key] = $media['public_url'];
            }
        }

        return $icons;
    }

    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array
    {
        $site = Site::query()->where('organization_id', $organizationId)->orderBy('id')->first();
        if (! $site) {
            return [];
        }
        $enabled = SiteLocale::query()->where('organization_id', $organizationId)->where('site_id', $site->id)->where('enabled', true)->select('locale_id');
        $pages = Page::query()->where('organization_id', $organizationId)->where('site_id', $site->id)
            ->with(['routes' => fn ($query) => $query->whereIn('locale_id', $enabled)->with(['locale', 'versions' => fn ($version) => $version->where('status', 'published')])])
            ->orderBy('id')->get();
        $result = [];
        foreach ($pages as $page) {
            $entry = CmsEntries::entry($page);
            if (! is_array($entry['published'] ?? null)) {
                continue;
            }
            $routes = CmsEntries::routesByLang($page);
            $route = $routes['en'] ?? $routes['fr'] ?? null;
            if (! $route) {
                continue;
            }
            $kind = (string) $entry['kind'];
            $id = in_array($kind, ['home', 'story'], true) ? $kind : basename($route->path);
            $paths = [];
            $socialMedia = [];
            foreach ($routes as $language => $localized) {
                $version = $localized->versions->sortByDesc('revision')->first();
                if ($version === null) {
                    continue;
                }
                $socialMedia[$language] = ['og' => $version->fields['og'] ?? null, 'cover' => $version->fields['cover'] ?? null];
                if (($path = PublicEditorialRoute::path($kind, $localized->path)) !== null) {
                    $paths[$language] = $path;
                }
            }
            $result[] = new PublishedEntry($id, $kind, (string) $entry['updated'], $entry['published'], paths: $paths, socialMediaByLanguage: $socialMedia);
        }

        $index = PublicEditorialRoute::index($result);
        $references = [];
        foreach ($result as $entry) {
            $references[] = $entry->published['cover'] ?? null;
            $references[] = $entry->published['og'] ?? null;
            foreach ($entry->socialMediaByLanguage() as $media) {
                $references[] = $media['og'] ?? null;
                $references[] = $media['cover'] ?? null;
            }
        }
        $publishedImages = $this->images->resolve($organizationId, $references);

        return array_map(function (PublishedEntry $entry) use ($index, $publishedImages): PublishedEntry {
            $content = $entry->published;
            foreach (['cover', 'og'] as $field) {
                $content[$field] = $this->images->reference($content[$field] ?? null, $publishedImages);
            }

            $socialMedia = $entry->socialMediaByLanguage();
            foreach ($socialMedia as $language => $media) {
                foreach (['cover', 'og'] as $field) {
                    $socialMedia[$language][$field] = $this->images->reference($media[$field] ?? null, $publishedImages);
                }
            }

            return new PublishedEntry($entry->id, $entry->kind, $entry->updated, $content, paths: PublicEditorialRoute::availablePaths($entry, $index), socialMediaByLanguage: $socialMedia);
        }, $result);
    }

    public function sitemapPages(int $organizationId): array
    {
        $siteId = Site::query()->where('organization_id', $organizationId)->orderBy('id')->value('id');
        if (! $siteId) {
            return [];
        }

        $routes = PageRoute::query()->where('organization_id', $organizationId)->where('site_id', $siteId)
            ->select('page_routes.*')->selectRaw(self::SEO_ENABLED_SQL)
            ->whereHas('page', fn ($query) => $query->where('template', 'custom'))
            ->with('locale')
            ->withExists(['versions as has_published_version' => fn ($query) => $query->where('status', 'published')])
            ->lazyById(200);

        $seen = [];
        $pages = [];
        foreach ($routes as $route) {
            // Exactly the aliases accepted by page(); preserve case and first matching ID.
            if (! preg_match('~^/([a-zA-Z0-9_-]{1,120})/?$~D', $route->path, $matches)
                && ! preg_match('~^/page/([a-zA-Z0-9_-]{1,120})$~D', $route->path, $matches)) {
                continue;
            }
            $slug = $matches[1];
            $language = PageBuilderBlocks::language($route->locale->tag);
            if ($language === null || isset($seen[$language][$slug])) {
                continue;
            }
            // A first matching draft/disabled route masks a later published alias just as in page().
            $seen[$language][$slug] = true;
            if ($route->getAttribute('seo_enabled') && $route->getAttribute('has_published_version')) {
                $pages[] = ['slug' => $slug, 'language' => $language];
            }
        }

        return $pages;
    }

    /** @return list<PublishedHomeLocale> */
    public function homeLocales(int $organizationId, string $organizationSlug): array
    {
        $site = Site::query()->where('organization_id', $organizationId)->orderBy('id')->first(['id', 'default_locale_id']);
        if (! $site) {
            return [];
        }

        $locales = Locale::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', SiteLocale::query()->where('organization_id', $organizationId)->where('site_id', $site->id)->where('enabled', true)->select('locale_id'))
            ->orderBy('id')
            ->get(['id', 'tag', 'label']);
        if ($locales->isEmpty()) {
            return [];
        }

        // Only direct, published home routes are offered; a draft or a
        // fallback in a different language is not a public locale choice.
        $homes = PageRoute::query()
            ->where('page_routes.organization_id', $organizationId)
            ->where('page_routes.path', '/')
            ->join('locales', fn ($join) => $join->on('locales.id', '=', 'page_routes.locale_id')->on('locales.organization_id', '=', 'page_routes.organization_id'))
            ->join('pages', fn ($join) => $join->on('pages.id', '=', 'page_routes.page_id')->on('pages.organization_id', '=', 'page_routes.organization_id'))
            ->select('page_routes.id', 'page_routes.site_id', 'page_routes.locale_id', 'locales.tag as route_locale_tag', 'pages.template as route_template')
            ->selectRaw(self::SEO_ENABLED_SQL)
            ->withExists(['versions as has_published_version' => fn ($query) => $query->where('status', 'published')])
            ->orderBy('page_routes.id')
            ->get();

        // The marketing renderer uses the first matching homepage template
        // in its actual supported languages, even if that route is a draft.
        // Mirror that identity before supplying the shorter canonical URL.
        $canonical = [];
        if ($organizationSlug === config('app.public_site_organization', 'elcomware-studio')) {
            foreach ($homes as $home) {
                $language = strtolower(explode('-', (string) $home->getAttribute('route_locale_tag'))[0]);
                if ($home->site_id === $site->id
                    && in_array($home->getAttribute('route_template'), ['front', 'home', 'landing'], true)
                    && in_array($language, PublicSiteSeo::LANGUAGES, true)) {
                    $canonical[$language] ??= $home;
                }
            }
        }

        // The general public route does not take a site id. Never advertise
        // an ambiguous URL which might resolve to another site of this org.
        $generic = $homes->filter(static fn (PageRoute $home): bool => (bool) $home->getAttribute('seo_enabled'))->groupBy('locale_id');
        $choices = [];
        foreach ($locales as $locale) {
            $language = strtolower(explode('-', $locale->tag)[0]);
            $route = $canonical[$language] ?? null;
            $rank = 100;
            if ($route && $route->locale_id === $locale->id && $route->getAttribute('has_published_version')) {
                $href = PublicSiteSeo::path($language, '');
                $rank = 1 + (int) array_search($language, PublicSiteSeo::LANGUAGES, true);
            } else {
                $matches = $generic->get($locale->id);
                $route = $matches?->count() === 1 ? $matches->first() : null;
                if (! $route || $route->site_id !== $site->id || ! $route->getAttribute('has_published_version')) {
                    continue;
                }
                $href = route('publishing.public.show', ['organization' => $organizationSlug, 'localeTag' => $locale->tag], false);
            }

            $label = trim((string) $locale->getAttribute('label'));
            $choices[] = [
                'rank' => $locale->id === $site->default_locale_id ? 0 : $rank,
                'locale' => new PublishedHomeLocale($locale->tag, $label !== '' ? $label : $locale->tag, $href),
            ];
        }
        usort($choices, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return array_column($choices, 'locale');
    }

    public function page(int $organizationId, string $lang, string $slug): ?PublishedPage
    {
        $site = Site::query()->where('organization_id', $organizationId)->orderBy('id')->first();
        if (! $site) {
            return null;
        }
        $home = $slug === '';
        $routes = PageRoute::query()->where('organization_id', $organizationId)->where('site_id', $site->id)
            ->select('page_routes.*')->selectRaw(self::SEO_ENABLED_SQL)
            ->whereIn('path', $home ? ['/'] : ['/'.$slug, '/'.$slug.'/', '/page/'.$slug])
            ->whereHas('page', fn ($query) => $query->whereIn('template', $home ? ['front', 'home', 'landing'] : ['custom']))
            ->with(['locale', 'versions' => fn ($query) => $query->where('status', 'published')->with('blocks')])
            ->orderBy('id')->get();

        $route = $routes->first(fn (PageRoute $item): bool => PageBuilderBlocks::language($item->locale->tag) === $lang);
        $version = $route?->versions->first();
        if (! $route || ($home && ! $route->getAttribute('seo_enabled')) || ! $version) {
            return null;
        }

        // Fall back per field, only to a visible section of the same published page.
        $english = [];
        if ($lang === 'fr') {
            $source = $routes->first(fn (PageRoute $item): bool => $item->page_id === $route->page_id && PageBuilderBlocks::language($item->locale->tag) === 'en' && (bool) $item->getAttribute('seo_enabled'));
            foreach ($source?->versions->first()->blocks ?? [] as $position => $block) {
                if (! ($block->settings['hidden'] ?? false)) {
                    $english[PageBuilderBlocks::key($block, $position)] = PageBuilderBlocks::copy((array) $block->body);
                }
            }
        }

        $blocks = [];
        foreach ($version->blocks as $position => $block) {
            $key = PageBuilderBlocks::key($block, $position);
            $section = PageBuilderBlocks::toClient($block, $key, $lang === 'fr' ? $block : null);
            if (! $section['visible'] || (! $home && $section['kind'] === 'built-in')) {
                continue;
            }
            if ($lang === 'fr') {
                $section['en'] = $english[$key] ?? PageBuilderBlocks::copy([]);
            }
            $blocks[] = $section;
        }

        $references = [];
        foreach ($blocks as $section) {
            if (is_array($section['media'] ?? null)) {
                array_push($references, ...$section['media']);
            }
        }
        $publishedImages = $this->images->resolve($organizationId, $references);
        foreach ($blocks as &$section) {
            $media = is_array($section['media'] ?? null) ? $section['media'] : [];
            $section['media'] = array_values(array_filter(array_map(fn ($item) => $this->images->reference($item, $publishedImages), $media)));
        }
        unset($section);

        $publishedLanguages = [];
        foreach ($home ? [] : ['en', 'fr'] as $language) {
            // Respect the same first matching localized route as the reader.
            $candidate = $routes->first(fn (PageRoute $item): bool => PageBuilderBlocks::language($item->locale->tag) === $language);
            if ($candidate !== null && $candidate->page_id === $route->page_id && $candidate->getAttribute('seo_enabled') && $candidate->versions->isNotEmpty()) {
                $publishedLanguages[] = $language;
            }
        }

        return new PublishedPage($version->title, $version->description, $blocks, $publishedLanguages);
    }
}
