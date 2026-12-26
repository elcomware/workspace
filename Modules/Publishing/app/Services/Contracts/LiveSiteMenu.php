<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Publishing\PublishedSiteMenu;
use App\Support\PublicEditorialRoute;
use App\Support\PublicSiteRoutes;
use App\Support\PublicSiteSeo;
use Illuminate\Support\Collection;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\MenuTree;
use Modules\Publishing\Services\PublicImageProjection;
use Modules\Publishing\Support\PageBuilderBlocks;

/** Public menu source: only relational published rows, scoped to site and enabled locale. */
final class LiveSiteMenu implements PublishedSiteMenu
{
    public function __construct(private readonly PublicImageProjection $images) {}

    public function forSite(int $organizationId, string $organizationSlug, string $language): ?array
    {
        $site = Site::query()->where('organization_id', $organizationId)->orderBy('id')->first();
        if ($site === null) {
            return null;
        }
        $published = Menu::query()->where('organization_id', $organizationId)->where('site_id', $site->id)->whereIn('placement', MenuTree::PLACEMENTS)->get();
        if ($published->isEmpty()) {
            // Unconfigured site setup is not an intentional empty publication.
            // Retain the existing reviewed bootstrap navigation until first publish.
            return null;
        }
        $blank = ['en' => '', 'fr' => ''];
        $result = ['header' => [], 'footer' => [], 'tagline' => $blank, 'cta' => $blank + ['id' => 'cta', 'href' => '#', 'icon' => 'messages', 'hidden' => true, 'resolved' => true]];
        foreach (MenuTree::SHORTCUTS as $placement) {
            if ($published->contains('placement', $placement)) {
                $result[$placement] = [];
            }
        }
        $locales = Locale::query()->where('organization_id', $organizationId)
            ->whereIn('id', SiteLocale::query()->where('organization_id', $organizationId)->where('site_id', $site->id)->where('enabled', true)->select('locale_id'))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$site->default_locale_id])->orderBy('id')->get();
        $locale = $locales->first(fn (Locale $candidate): bool => PageBuilderBlocks::language($candidate->tag) === $language);
        if ($locale === null) {
            return $result;
        }
        $menus = $published->where('locale_id', $locale->id)->keyBy('placement');
        $items = MenuItem::query()->where('organization_id', $organizationId)->whereIn('menu_id', $menus->pluck('id'))->orderBy('position')->orderBy('id')->get();
        $routes = PageRoute::query()->where('organization_id', $organizationId)->where('site_id', $site->id)
            ->whereIn('locale_id', $locales->pluck('id'))->whereIn('id', $items->pluck('route_id')->filter()->unique())
            ->whereHas('versions', fn ($query) => $query->where('organization_id', $organizationId)->where('status', 'published'))
            ->whereHas('page', fn ($query) => $query->where('organization_id', $organizationId)->where('site_id', $site->id))
            ->with(['page', 'locale'])->get()->keyBy('id');
        $publishedImages = $this->images->resolve($organizationId, array_values($items->map(fn (MenuItem $item) => $item->getAttribute('icon_media'))->all()));
        $byMenu = $items->groupBy('menu_id');
        $enabledLanguages = $locales->map(fn (Locale $l): ?string => PageBuilderBlocks::language($l->tag))->filter()->unique()->values()->all();
        foreach (MenuTree::PLACEMENTS as $placement) {
            $menu = $menus->get($placement);
            if ($menu === null) {
                continue;
            }
            $own = $byMenu->get($menu->id, collect());
            $nodes = $this->tree($own, $routes, $locale, $organizationSlug, $language, $enabledLanguages, null, MenuTree::flat($placement) ? 2 : 0, $publishedImages);
            if ($placement === 'cta') {
                $result['cta'] = $nodes[0] ?? $result['cta'];
            } else {
                $result[$placement] = $nodes;
                if ($placement === 'footer') {
                    $result['tagline'] = $this->text((string) $menu->tagline, $language);
                }
            }
        }

        return $result;
    }

    /** @return array{en:string,fr:string} */
    private function text(string $value, string $language): array
    {
        return ['en' => $language === 'en' ? $value : '', 'fr' => $language === 'fr' ? $value : ''];
    }

    /**
     * @param  Collection<int, MenuItem>  $items
     * @param  Collection<int, PageRoute>  $routes
     * @param  array<int,string>  $enabled
     * @param  array<int,array{id:int,asset_id:int,version_id:int,title:string,public_url:string,url:string}>  $publishedImages
     * @return list<array<string,mixed>>
     */
    private function tree(Collection $items, Collection $routes, Locale $locale, string $slug, string $language, array $enabled, ?int $parent, int $depth, array $publishedImages): array
    {
        $nodes = [];
        foreach ($items->whereStrict('parent_id', $parent) as $item) {
            if ((bool) $item->getAttribute('hidden') || trim($item->label) === '') {
                continue;
            }
            $href = $item->route_id !== null
                ? $this->routeHref($routes->get($item->route_id))
                : $this->localOrExternalHref((string) $item->external_url, $slug, $locale->tag, $language, $enabled);
            if ($href === null) {
                continue;
            }
            $icon = $this->images->reference($item->getAttribute('icon_media'), $publishedImages);
            $url = $icon === null ? null : $this->publicIcon($icon['public_url']);
            $node = $this->text($item->label, $language) + [
                'id' => $item->key ?? 'item-'.substr(hash('sha256', $item->id.':'.$item->menu_id), 0, 16),
                'href' => $href, 'icon' => $item->icon ?? 'link', 'hidden' => false,
                'desc' => $this->text((string) $item->description, $language),
                'iconMedia' => $url, 'resolved' => true,
            ];
            if ($depth < 2) {
                $node[$depth === 0 ? 'columns' : 'links'] = $this->tree($items, $routes, $locale, $slug, $language, $enabled, $item->id, $depth + 1, $publishedImages);
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    private function routeHref(?PageRoute $route): ?string
    {
        if ($route === null || ($language = PageBuilderBlocks::language($route->locale->tag)) === null) {
            return null;
        }
        $path = trim($route->path, '/');
        if ($path === '' || $path === 'home') {
            return PublicSiteSeo::path($language, '');
        }
        if (($editorial = PublicEditorialRoute::path($route->page->kind, $path)) !== null) {
            return PublicSiteSeo::path($language, $editorial);
        }
        if (PublicSiteRoutes::knownBriefSource($path) !== null || PublicSiteRoutes::offerAlias($path) !== null) {
            return PublicSiteSeo::path($language, $path);
        }
        if ($route->page->template === 'custom' && preg_match('~^(?:page/)?([a-zA-Z0-9_-]{1,120})$~D', $path, $match) === 1) {
            return PublicSiteSeo::path($language, 'page').'?slug='.rawurlencode($match[1]);
        }

        return null;
    }

    /** @param array<int,string> $enabled */
    private function localOrExternalHref(string $href, string $slug, string $tag, string $language, array $enabled): ?string
    {
        if ($href === '' || strlen($href) > 500 || preg_match('/[\s\\\\\x00-\x1f\x7f]/', rawurldecode($href)) === 1) {
            return null;
        }
        if (preg_match('~^https://~i', $href) === 1) {
            return $this->https($href);
        }
        $base = MenuTree::publicBase($slug, $tag);
        if (str_starts_with($href, $base.'/')) {
            $href = substr($href, strlen($base));
        }
        $parts = parse_url($href);
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';
        if (preg_match('~^/[A-Za-z0-9/_-]*$~D', $path) !== 1 || str_contains($path, '//') || str_starts_with($path, '/site/')) {
            return null;
        }
        $suffix = isset($parts['query']) ? '?'.$parts['query'] : '';
        $suffix .= isset($parts['fragment']) ? '#'.$parts['fragment'] : '';
        $path = rtrim($path, '/');
        if ($path === '/office') {
            return ($parts['fragment'] ?? '') === 'portal' ? '/portal' : '/login';
        }
        if (in_array($path, ['/login', '/portal', '/dashboard'], true)) {
            return $path.$suffix;
        }
        if (preg_match('~^/(en|fr)(?:/|$)~', $path, $match) === 1) {
            $language = $match[1];
            if (! in_array($language, $enabled, true)) {
                return null;
            }
            $path = substr($path, strlen($match[0]));
        }
        $path = trim($path, '/');
        if ($path === 'home') {
            $path = '';
        }
        if ($path === '' || PublicSiteRoutes::knownBriefSource($path) !== null || PublicSiteRoutes::offerAlias($path) !== null) {
            return PublicSiteSeo::path($language, $path).$suffix;
        }
        // Explicit workspace destinations remain behind the application's
        // usual authentication, tenant and resource policies.
        if (preg_match('~^work/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $path) === 1) {
            return '/'.$path.$suffix;
        }

        return null;
    }

    private function publicIcon(string $url): ?string
    {
        if (strlen($url) > 2048 || preg_match('/[\s\\\\\x00-\x1f\x7f]/', rawurldecode($url)) === 1) {
            return null;
        }
        if (str_starts_with($url, '/storage/') && ! str_contains(rawurldecode($url), '..') && ! str_contains($url, '//')) {
            return $url;
        }

        return $this->https($url);
    }

    private function https(string $href): ?string
    {
        $parts = parse_url($href);

        return is_array($parts) && strtolower((string) ($parts['scheme'] ?? '')) === 'https' && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass']) ? $href : null;
    }
}
