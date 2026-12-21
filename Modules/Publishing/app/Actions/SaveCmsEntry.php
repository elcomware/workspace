<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\CmsEntries;

/**
 * Saves a website CMS record (prototype "entry") in both languages: a draft
 * revision per language route, then optionally publishes those revisions or
 * takes the live ones off the site ("hide"), keeping them as history.
 */
final class SaveCmsEntry
{
    public function __construct(
        private readonly SaveDraftRevision $drafts,
        private readonly PublishPageVersion $publisher,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $content  validated prototype Content
     * @param  'draft'|'publish'|'hide'  $action
     */
    public function handle(Organization $organization, Membership $actor, ?Page $page, string $kind, array $content, string $action): Page
    {
        return DB::transaction(function () use ($organization, $actor, $page, $kind, $content, $action): Page {
            $page ??= $this->createPage($organization, $actor, $kind, $content);
            abort_unless($page->organization_id === $organization->id, 404);
            $page->load('routes.locale');

            $routes = CmsEntries::routesByLang($page);
            foreach (CmsEntries::LANGS as $lang) {
                $routes[$lang] ??= $this->addRoute($organization, $page, $lang, $routes);
            }

            foreach (CmsEntries::LANGS as $lang) {
                $copy = $content[$lang];
                $title = trim((string) $copy['title']);
                $version = $this->drafts->handle(
                    $organization,
                    $actor,
                    $routes[$lang],
                    $title === '' ? CmsEntries::UNTITLED : Str::limit($title, 200, ''),
                    Str::limit(trim((string) $copy['summary']), 320, ''),
                    null,
                    CmsEntries::fields($content, $lang),
                );

                if ($action === 'publish') {
                    $this->publisher->handle($organization, $actor, $version);
                } elseif ($action === 'hide') {
                    PageVersion::query()
                        ->where('organization_id', $organization->id)
                        ->where('route_id', $routes[$lang]->id)
                        ->where('status', 'published')
                        ->update(['status' => 'archived', 'updated_at' => now()]);
                }
            }

            if ($action === 'hide') {
                $this->audit->record($organization, $actor, 'page.unpublished', 'page', $page->id);
            }

            $page->touch();

            return $page;
        });
    }

    /** @param  array<string, mixed>  $content */
    private function createPage(Organization $organization, Membership $actor, string $kind, array $content): Page
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($site === null) {
            throw ValidationException::withMessages(['content' => 'Create a website before adding content.']);
        }

        $name = trim((string) ($content['en']['title'] ?: $content['fr']['title'])) ?: 'Untitled';
        $page = Page::create([
            'organization_id' => $organization->id,
            'site_id' => $site->id,
            'parent_id' => null,
            'kind' => $kind,
            'internal_name' => Str::limit($name, 180, ''),
            'template' => $kind,
            'author_id' => $actor->id,
        ]);

        $this->audit->record($organization, $actor, 'page.created', 'page', $page->id, ['kind' => $kind]);

        return $page;
    }

    /** @param  array<string, PageRoute|null>  $routes */
    private function addRoute(Organization $organization, Page $page, string $lang, array $routes): PageRoute
    {
        $locale = SiteLocale::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $page->site_id)
            ->where('enabled', true)
            ->with('locale:id,tag')
            ->get()
            ->map(fn (SiteLocale $siteLocale) => $siteLocale->locale)
            ->first(fn ($locale): bool => CmsEntries::langOf($locale->tag) === $lang);
        if ($locale === null) {
            throw ValidationException::withMessages(['content' => 'Enable an '.($lang === 'en' ? 'English' : 'French').' locale on the website first.']);
        }

        $existing = collect($routes)->filter()->first();
        $prefix = match ($page->kind) {
            'work' => '/work/',
            'article' => '/journal/',
            'service' => '/services/',
            default => '/',
        };
        $base = $existing instanceof PageRoute ? $existing->path : $prefix.(Str::slug($page->internal_name) ?: 'page-'.$page->id);
        $path = $base;
        for ($n = 2; PageRoute::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $page->site_id)
            ->where('locale_id', $locale->id)
            ->where('path', $path)
            ->exists(); $n++) {
            $path = $base.'-'.$n;
        }

        $route = PageRoute::create([
            'organization_id' => $organization->id,
            'site_id' => $page->site_id,
            'page_id' => $page->id,
            'locale_id' => $locale->id,
            'path' => $path,
        ]);
        $route->setRelation('locale', $locale);

        return $route;
    }
}
