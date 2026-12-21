<?php

namespace Modules\Publishing\Http\Controllers;

use App\Models\Organization;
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

        $menus = Menu::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $matchedRoute->site_id)
            ->where('locale_id', $matchedRoute->locale_id)
            ->with('items.route:id,path')
            ->get(['id', 'placement'])
            ->mapWithKeys(fn (Menu $menu): array => [
                $menu->placement => $menu->items->map(fn (MenuItem $item): array => [
                    'id' => $item->id,
                    'label' => $item->label,
                    'href' => $item->external_url ?? ($item->route
                        ? route('publishing.public.show', [
                            'organization' => $organization->slug,
                            'localeTag' => $enabledLocale->locale->tag,
                            'path' => ltrim($item->route->path, '/'),
                        ])
                        : '#'),
                    'external' => $item->external_url !== null,
                ])->all(),
            ])
            ->all();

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
}
