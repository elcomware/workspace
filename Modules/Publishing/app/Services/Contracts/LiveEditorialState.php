<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Publishing\NullPublishedEditorialState;
use App\Contracts\Publishing\PublishedEditorialState;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\CmsEntries;

final class LiveEditorialState implements PublishedEditorialState
{
    public function forOrganization(int $organizationId): array
    {
        $result = (new NullPublishedEditorialState)->forOrganization($organizationId);
        $siteId = Site::query()->where('organization_id', $organizationId)->orderBy('id')->value('id');
        if (! $siteId) {
            return $result;
        }
        $enabled = SiteLocale::query()->where('organization_id', $organizationId)->where('site_id', $siteId)->where('enabled', true)->pluck('locale_id')->all();
        $routes = PageRoute::query()->where('organization_id', $organizationId)->where('site_id', $siteId)
            ->whereHas('page', fn ($q) => $q->where('kind', 'story')->orWhereIn('template', ['front', 'home', 'landing']))
            ->with(['locale', 'page'])
            ->withExists(['versions as has_published' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('id')->get();
        foreach (['home', 'story'] as $kind) {
            $candidates = $routes->filter(fn (PageRoute $route): bool => $kind === 'home'
                ? $route->path === '/' && in_array($route->page->template, ['front', 'home', 'landing'], true)
                : CmsEntries::kindOf($route->page) === 'story');
            if ($candidates->isEmpty()) {
                continue;
            }
            foreach (['en', 'fr'] as $lang) {
                $route = $candidates->first(fn (PageRoute $route): bool => CmsEntries::langOf($route->locale->tag) === $lang);
                $result[$kind][$lang] = $route !== null && in_array($route->locale_id, $enabled, true)
                    && (bool) $route->getAttribute('has_published') ? 'published' : 'unavailable';
            }
        }

        return $result;
    }
}
