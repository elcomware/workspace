<?php

namespace Modules\Publishing\Queries;

use App\Models\Membership;
use App\Models\Organization;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Support\PageBuilderBlocks;
use Modules\Publishing\Support\PageBuilderOfferCta;

/**
 * Inertia props for the page builder (prototype office/Pages.tsx).
 *
 * Every page is shown as the prototype's `Layout`: one ordered list of
 * sections carrying an English and a French copy. A section is one content
 * block per locale route, matched across locales by `settings.key`. `draft`
 * is built from the newest revision of each route, `live` from the published
 * one (null while the English route has nothing published).
 */
final class PageBuilderScreenData
{
    public function __construct(private readonly PageBuilderOfferCta $offerCta) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        // Rank only revision identifiers in SQL: historical block bodies and
        // revision attributes are not needed by the builder.
        $rankedVersions = PageVersion::query()
            ->where('organization_id', $organization->id)
            ->select(['id', 'revision'])
            ->selectRaw('max(revision) over (partition by route_id) as latest_revision')
            ->selectRaw("max(case when status = 'published' then revision end) over (partition by route_id) as published_revision")
            ->selectRaw('max(updated_at) over (partition by route_id) as route_updated_at');
        $selectedVersions = DB::query()->fromSub($rankedVersions, 'builder_versions')
            ->select(['id', 'route_updated_at'])
            ->where(static fn ($q) => $q->whereColumn('revision', 'latest_revision')
                ->orWhereColumn('revision', 'published_revision'));

        $pages = Page::query()
            ->where('organization_id', $organization->id)
            ->with([
                'routes' => static fn (HasMany $routes) => $routes->orderBy('page_routes.id'),
                'routes.locale:id,tag',
                'routes.versions' => static fn (HasMany $versions) => $versions
                    ->joinSub($selectedVersions, 'builder_selected', 'builder_selected.id', '=', 'page_versions.id')
                    ->select(['page_versions.*', 'builder_selected.route_updated_at'])
                    ->withCasts(['route_updated_at' => 'datetime'])
                    ->with('blocks'),
            ])
            ->orderBy('id')
            ->get();

        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->value('id');
        $publicSiteId = $organization->slug === config('app.public_site_organization', 'elcomware-studio') ? $site : null;
        $creationState = $site === null
            ? 'no_site'
            : (SiteLocale::query()->where('site_locales.organization_id', $organization->id)->where('site_id', $site)
                ->where('enabled', true)
                ->join('locales', fn ($join) => $join->on('locales.id', '=', 'site_locales.locale_id')->on('locales.organization_id', '=', 'site_locales.organization_id'))
                ->pluck('locales.tag')->contains(fn (string $tag): bool => PageBuilderBlocks::language($tag) === 'en')
                ? 'ready' : 'needs_english');
        $rows = [];
        foreach ($pages as $page) {
            $row = $this->pageRow($page);
            if ($row !== null) {
                if ($page->site_id === $publicSiteId && $page->template === 'custom') {
                    $row['publicSlug'] = basename((string) $row['path']);
                } elseif ($page->site_id === $publicSiteId && $row['template'] === 'home' && $row['path'] === '/') {
                    $row['publicHome'] = true;
                }
                $rows[] = $row;
            }
        }

        return [
            'pages' => $rows,
            'creationState' => $creationState,
            'publicBase' => '/site/'.$organization->slug,
            'publishedOffers' => $publicSiteId === null ? [] : $this->offerCta->options($organization),
        ];
    }

    /** @return array<string, mixed>|null */
    private function pageRow(Page $page): ?array
    {
        /** @var array<string, PageRoute> $routes */
        $routes = [];
        foreach ($page->routes as $route) {
            $lang = PageBuilderBlocks::language($route->locale->tag ?? '');
            if ($lang !== null && ! isset($routes[$lang])) {
                $routes[$lang] = $route;
            }
        }

        $en = $routes['en'] ?? null;
        if ($en === null) {
            return null;
        }
        $fr = $routes['fr'] ?? null;

        $newest = fn (?PageRoute $route): ?PageVersion => $route?->versions->first();
        $published = fn (?PageRoute $route): ?PageVersion => $route?->versions->firstWhere('status', 'published');

        $draftEn = $newest($en);
        $liveEn = $published($en);
        $template = PageBuilderBlocks::templateId($page->template);

        return [
            'id' => (string) $page->id,
            'template' => $template,
            'path' => $en->path,
            'locales' => [
                'en' => $en->locale->tag ?? 'en-GB',
                'fr' => $fr !== null ? ($fr->locale->tag ?? 'fr-TG') : null,
            ],
            'updated' => $page->routes
                ->max(static function (PageRoute $route): ?string {
                    $updated = $route->versions->first()?->getAttribute('route_updated_at');

                    return $updated instanceof CarbonInterface ? $updated->toISOString() : null;
                }),
            'summary' => [
                'en' => ['title' => $liveEn->title ?? $draftEn->title ?? '', 'summary' => $liveEn->description ?? $draftEn->description ?? ''],
                'fr' => ['title' => $published($fr)->title ?? $newest($fr)->title ?? '', 'summary' => $published($fr)->description ?? $newest($fr)->description ?? ''],
            ],
            'draft' => $draftEn === null ? null : $this->layout($page, $en->path, $draftEn, $newest($fr)),
            'live' => $liveEn === null ? null : $this->layout($page, $en->path, $liveEn, $published($fr)),
        ];
    }

    /** @return array<string, mixed> */
    private function layout(Page $page, string $path, PageVersion $en, ?PageVersion $fr): array
    {
        $french = [];
        foreach ($fr !== null ? $fr->blocks : [] as $position => $block) {
            $french[PageBuilderBlocks::key($block, $position)] = $block;
        }

        $description = ['en' => $en->description ?? '', 'fr' => $fr->description ?? ''];
        $frTitle = $fr !== null && $fr->title !== $en->title ? $fr->title : '';

        return [
            'id' => (string) $page->id,
            'title' => ['en' => $en->title, 'fr' => $frTitle],
            'slug' => $path,
            'blocks' => $en->blocks->values()->map(function (ContentBlock $block, int $position) use ($french): array {
                $key = PageBuilderBlocks::key($block, $position);

                return PageBuilderBlocks::toClient($block, $key, $french[$key] ?? null);
            })->all(),
            ...($page->template === 'custom' && ($description['en'] !== '' || $description['fr'] !== '')
                ? ['description' => $description]
                : []),
        ];
    }
}
