<?php

namespace Modules\Publishing\Queries;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\PublicEditorialRoute;
use App\Support\PublicSiteSeo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Services\Contracts\LiveWebsite;

/** Inertia props for the website CMS screen (prototype office/CMS.tsx, view "cms"). */
final class CmsScreenData
{
    public function __construct(private readonly LiveWebsite $website) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($site === null) {
            return ['entries' => [], 'urls' => (object) [], 'home' => ['en' => null, 'fr' => null], 'proofHome' => []];
        }

        // Count only archived publications, not abandoned drafts, in revision order.
        $rankedVersions = PageVersion::query()
            ->where('organization_id', $organization->id)
            ->whereIn('route_id', PageRoute::query()
                ->where('organization_id', $organization->id)->where('site_id', $site->id)->select('id'))
            ->select(['id', 'revision', 'status', 'published_at'])
            ->selectRaw('max(revision) over (partition by route_id) as latest_revision')
            ->selectRaw("max(case when status = 'published' then revision end) over (partition by route_id) as published_revision")
            ->selectRaw('max(updated_at) over (partition by route_id) as route_updated_at')
            ->selectRaw("count(case when status = 'archived' and published_at is not null then 1 end) over (partition by route_id order by revision desc rows unbounded preceding) as archive_rank");
        $selectedVersions = DB::query()->fromSub($rankedVersions, 'cms_versions')
            ->select(['id', 'route_updated_at'])
            ->where(static fn ($versions) => $versions
                ->whereColumn('revision', 'latest_revision')
                ->orWhereColumn('revision', 'published_revision')
                ->orWhere(static fn ($history) => $history
                    ->where('status', 'archived')
                    ->whereNotNull('published_at')
                    ->where('archive_rank', '<=', CmsEntries::HISTORY_LIMIT)));

        $pages = Page::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->with([
                'routes.locale:id,tag',
                'routes.versions' => static fn (HasMany $versions) => $versions
                    ->joinSub($selectedVersions, 'cms_selected', 'cms_selected.id', '=', 'page_versions.id')
                    ->select(['page_versions.*', 'cms_selected.route_updated_at'])
                    ->withCasts(['route_updated_at' => 'datetime']),
            ])
            ->orderBy('id')
            ->get();

        // Match the same first-site, direct enabled/published identities as
        // the public locale switcher. A fallback or another tenant is not a
        // valid live link for the locale currently being edited.
        $native = $organization->slug === config('app.public_site_organization', 'elcomware-studio');
        $homeLocales = collect($this->website->homeLocales($organization->id, $organization->slug))->keyBy('tag');
        $enabled = SiteLocale::query()->where('organization_id', $organization->id)
            ->where('site_id', $site->id)->where('enabled', true)->pluck('locale_id')->all();
        $genericCounts = $native ? collect() : PageRoute::query()->where('organization_id', $organization->id)
            ->whereIn('locale_id', $enabled)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('site_locales')
                    ->whereColumn('site_locales.organization_id', 'page_routes.organization_id')
                    ->whereColumn('site_locales.site_id', 'page_routes.site_id')
                    ->whereColumn('site_locales.locale_id', 'page_routes.locale_id')
                    ->where('site_locales.enabled', true);
            })
            ->selectRaw('locale_id, path, count(*) as matches')
            ->groupBy('locale_id', 'path')->get()
            ->mapWithKeys(fn (PageRoute $route): array => [$route->locale_id.':'.$route->path => (int) $route->getAttribute('matches')]);
        $editorialIndex = $native ? PublicEditorialRoute::index($this->website->entries($organization->id)) : [];
        $nativeHomes = [];
        $publicIds = [];
        foreach ($pages as $page) {
            $kind = CmsEntries::kindOf($page);
            $routes = CmsEntries::routesByLang($page);
            if ($kind !== null) {
                $source = $routes['en'] ?? $routes['fr'] ?? null;
                if ($source) {
                    $id = in_array($kind, ['home', 'story'], true) ? $kind : basename($source->path);
                    $publicIds[$id] = ($publicIds[$id] ?? 0) + 1;
                }
            }
            if ($native && in_array($page->template, ['front', 'home', 'landing'], true)) {
                foreach ($page->routes as $route) {
                    $lang = CmsEntries::langOf($route->locale->tag);
                    if ($lang !== null && $route->path === '/' && (! isset($nativeHomes[$lang]) || $route->id < $nativeHomes[$lang]->id)) {
                        $nativeHomes[$lang] = $route;
                    }
                }
            }
        }
        // Even a draft-only native page can be proofed privately. The URL is
        // public content only; the editor sends its unsaved data in memory.
        $proofHome = [];
        foreach ($nativeHomes as $lang => $route) {
            if (in_array($route->locale_id, $enabled, true)) {
                $proofHome[$lang] = PublicSiteSeo::path($lang, '');
            }
        }

        $entries = [];
        $urls = [];
        $home = ['en' => null, 'fr' => null];
        foreach ($pages as $page) {
            $routeUpdated = [];
            foreach ($page->routes as $route) {
                $updated = $route->versions->first()?->getAttribute('route_updated_at');
                if ($updated instanceof CarbonInterface) {
                    $routeUpdated[$route->id] = $updated;
                }
            }
            $entry = CmsEntries::entry($page, $routeUpdated);
            if ($entry === null) {
                continue;
            }
            $links = [];
            $routes = CmsEntries::routesByLang($page);
            $source = $routes['en'] ?? $routes['fr'] ?? null;
            $kind = $entry['kind'];
            $publicId = in_array($kind, ['home', 'story'], true) ? $kind : ($source ? basename($source->path) : '');
            foreach ($routes as $lang => $route) {
                if (! in_array($route->locale_id, $enabled, true) || ! $route->versions->contains('status', 'published')) {
                    continue;
                }
                if ($kind === 'home') {
                    $published = $homeLocales->get($route->locale->tag);
                    if ($published !== null && $route->path === '/') {
                        $links[$lang] = str_starts_with($published->href, '/site/')
                            ? $this->publicUrl($organization, $route)
                            : $published->href;
                    }
                } elseif ($native) {
                    if ($kind === 'story') {
                        if (($publicIds[$publicId] ?? 0) === 1) {
                            $links[$lang] = PublicSiteSeo::path($lang, 'about');
                        }
                    } elseif (($path = PublicEditorialRoute::path($kind, $route->path)) !== null) {
                        $published = PublicEditorialRoute::find($editorialIndex, $lang, $path);
                        if ($published !== null && $published->kind === $kind && $published->id === $publicId) {
                            $links[$lang] = PublicSiteSeo::path($lang, $path);
                        }
                    }
                } elseif (($genericCounts->get($route->locale_id.':'.$route->path) ?? 0) === 1) {
                    $links[$lang] = $this->publicUrl($organization, $route);
                }
            }
            if ($kind === 'home') {
                $home = [...$home, ...$links];
            }
            $entries[] = $entry;
            $urls[$entry['id']] = $links;
        }

        usort($entries, fn (array $a, array $b): int => [array_search($a['kind'], CmsEntries::KINDS, true), (int) $a['id']]
            <=> [array_search($b['kind'], CmsEntries::KINDS, true), (int) $b['id']]);

        return [
            'entries' => $entries,
            'urls' => (object) $urls,
            'home' => $home,
            'proofHome' => $proofHome,
        ];
    }

    private function publicUrl(Organization $organization, PageRoute $route): string
    {
        return '/site/'.$organization->slug.'/'.$route->locale->tag.'/'.ltrim($route->path, '/');
    }
}
