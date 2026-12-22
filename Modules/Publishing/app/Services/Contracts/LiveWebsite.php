<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedMenuIcons;
use App\Contracts\Publishing\PublishedPage;
use App\Contracts\Publishing\PublishedWebsite;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Support\PageBuilderBlocks;

final class LiveWebsite implements PublishedMenuIcons, PublishedWebsite
{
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
        foreach ($items as $item) {
            $media = $item->getAttribute('icon_media');
            if ($item->key && is_array($media) && is_string($media['public_url'] ?? null)) {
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
        $pages = Page::query()->where('organization_id', $organizationId)->where('site_id', $site->id)->with(['routes.locale', 'routes.versions' => fn ($query) => $query->where('status', 'published')])->orderBy('id')->get();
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
            $result[] = new PublishedEntry($id, $kind, (string) $entry['updated'], $entry['published']);
        }

        return $result;
    }

    public function page(int $organizationId, string $lang, string $slug): ?PublishedPage
    {
        $site = Site::query()->where('organization_id', $organizationId)->orderBy('id')->first();
        if (! $site) {
            return null;
        }
        $home = $slug === '';
        $routes = PageRoute::query()->where('organization_id', $organizationId)->where('site_id', $site->id)
            ->when(! $home, fn ($query) => $query->select('page_routes.*')
                ->selectRaw('exists (select 1 from site_locales where site_locales.site_id = page_routes.site_id and site_locales.locale_id = page_routes.locale_id and site_locales.organization_id = page_routes.organization_id and site_locales.enabled) as seo_enabled'))
            ->whereIn('path', $home ? ['/'] : ['/'.$slug, '/'.$slug.'/', '/page/'.$slug])
            ->whereHas('page', fn ($query) => $query->whereIn('template', $home ? ['front', 'home', 'landing'] : ['custom']))
            ->with(['locale', 'versions' => fn ($query) => $query->where('status', 'published')->with('blocks')])
            ->orderBy('id')->get();

        $route = $routes->first(fn (PageRoute $item): bool => PageBuilderBlocks::language($item->locale->tag) === $lang);
        $version = $route?->versions->first();
        if (! $route || ! $version) {
            return null;
        }

        // Fall back per field, only to a visible section of the same published page.
        $english = [];
        if ($lang === 'fr') {
            $source = $routes->first(fn (PageRoute $item): bool => $item->page_id === $route->page_id && PageBuilderBlocks::language($item->locale->tag) === 'en');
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
