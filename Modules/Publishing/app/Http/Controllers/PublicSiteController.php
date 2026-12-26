<?php

namespace Modules\Publishing\Http\Controllers;

use App\Models\Organization;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\HierarchyGuard;
use Modules\Publishing\Services\MenuTree;

final class PublicSiteController
{
    public function __construct(private readonly HierarchyGuard $guard) {}

    public function show(Organization $organization, string $localeTag, string $path = '/'): Response
    {
        $requestedLocale = Locale::query()
            ->where('organization_id', $organization->id)
            ->where('tag', $localeTag)
            ->first();

        abort_unless($requestedLocale instanceof Locale, 404);

        $normalizedPath = '/'.ltrim(trim($path), '/');
        $chain = $this->guard->resolveFallbackChain($requestedLocale);

        $matchedRoute = null;
        $matchedVersion = null;
        $usedFallback = false;

        foreach ($chain as $index => $candidateLocale) {
            $route = PageRoute::query()
                ->where('organization_id', $organization->id)
                ->where('locale_id', $candidateLocale->id)
                ->where('path', $normalizedPath)
                ->whereExists(function ($query) use ($organization, $candidateLocale): void {
                    $query->selectRaw('1')
                        ->from('site_locales')
                        ->whereColumn('site_locales.site_id', 'page_routes.site_id')
                        ->where('site_locales.organization_id', $organization->id)
                        ->where('site_locales.locale_id', $candidateLocale->id)
                        ->where('site_locales.enabled', true);
                })
                ->first();

            if (! $route) {
                continue;
            }

            $version = PageVersion::query()
                ->where('organization_id', $organization->id)
                ->where('route_id', $route->id)
                ->where('status', 'published')
                ->with('blocks')
                ->first();

            if ($version) {
                $matchedRoute = $route;
                $matchedVersion = $version;
                $usedFallback = $index > 0;
                break;
            }
        }

        abort_unless($matchedRoute instanceof PageRoute, 404);

        $enabledLocale = SiteLocale::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $matchedRoute->site_id)
            ->where('locale_id', $matchedRoute->locale_id)
            ->where('enabled', true)
            ->with(['site:id,name,hostname,contacts,social_links', 'locale:id,tag,direction'])
            ->firstOrFail();

        $allowedLocales = SiteLocale::query()->where('organization_id', $organization->id)
            ->where('site_id', $matchedRoute->site_id)->where('enabled', true)->pluck('locale_id')->all();

        $menus = Menu::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $matchedRoute->site_id)
            ->where('locale_id', $matchedRoute->locale_id)
            ->with(['items' => fn ($query) => $query->where('organization_id', $organization->id)->orderBy('id')->with(['route' => fn ($routes) => $routes->where('organization_id', $organization->id)
                ->where('site_id', $matchedRoute->site_id)->whereIn('locale_id', $allowedLocales)
                ->whereHas('versions', fn ($versions) => $versions->where('organization_id', $organization->id)->where('status', 'published'))
                ->with('locale:id,tag')])])
            ->get(['id', 'placement'])
            ->mapWithKeys(fn (Menu $menu): array => [
                $menu->placement => $this->visibleMenuItems($menu->items, $organization->slug),
            ])->all();

        return Inertia::render('publishing/public-page', [
            'organization' => $organization->only('name', 'slug'),
            'site' => [
                'name' => $enabledLocale->site->name,
                'hostname' => $enabledLocale->site->hostname,
                'contacts' => $enabledLocale->site->contacts,
            ],
            'locale' => [
                'tag' => $enabledLocale->locale->tag,
                'direction' => $enabledLocale->locale->direction,
            ],
            'usedFallback' => $usedFallback,
            'page' => [
                'title' => $matchedVersion->title,
                'description' => $matchedVersion->description,
                'revision' => $matchedVersion->revision,
                'published_at' => $matchedVersion->published_at?->toISOString(),
                'blocks' => $matchedVersion->blocks->map(fn (ContentBlock $b): array => [
                    'id' => $b->id,
                    'kind' => $b->kind,
                    'settings' => $b->settings,
                    'body' => $b->body,
                ])->all(),
            ],
            'menus' => $menus,
        ]);
    }

    /**
     * The generic public route uses a simple flat navigation presentation, but
     * still follows the published tree's parent-first order and visibility.
     *
     * @param  Collection<int,MenuItem>  $items
     * @return list<array{id:int,label:string,href:string,external:bool}>
     */
    private function visibleMenuItems(Collection $items, string $organizationSlug, ?int $parent = null, int $depth = 0): array
    {
        if ($depth > 2) {
            return [];
        }
        $visible = [];
        foreach ($items->whereStrict('parent_id', $parent) as $item) {
            if ((bool) $item->getAttribute('hidden') || trim($item->label) === '') {
                continue;
            }
            $href = $item->external_url;
            if ($item->route_id !== null) {
                $href = $item->route === null ? null : route('publishing.public.show', [
                    'organization' => $organizationSlug,
                    'localeTag' => $item->route->locale->tag,
                    'path' => ltrim($item->route->path, '/'),
                ], absolute: false);
            }
            if ($href === null || str_starts_with($href, 'page:') || ! MenuTree::validHref($href) || str_contains(rawurldecode($href), '/..') || preg_match('/[\x00-\x1f\x7f\\\\\s]/', rawurldecode($href)) === 1) {
                continue;
            }
            $visible[] = ['id' => $item->id, 'label' => $item->label, 'href' => $href, 'external' => $item->external_url !== null];
            $visible = [...$visible, ...$this->visibleMenuItems($items, $organizationSlug, $item->id, $depth + 1)];
        }

        return $visible;
    }
}
