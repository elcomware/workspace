<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Support\PageBuilderBlocks;
use Modules\Publishing\Support\PageBuilderOfferCta;

/**
 * "New page" in the page builder: a custom page on the organisation's site
 * with one route per enabled locale at the same path, and a first draft
 * revision holding a single section.
 */
final class CreateBuilderPage
{
    public function __construct(
        private readonly SaveDraftRevision $save,
        private readonly PageBuilderOfferCta $offerCta,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $sections
     */
    public function handle(Organization $organization, Membership $actor, string $title, ?string $french, string $slug, array $sections): Page
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if (! $site instanceof Site) {
            throw ValidationException::withMessages(['title' => 'Create a website before adding pages.']);
        }

        $this->offerCta->validate($organization, $site->id, 'custom', $sections);

        $path = '/'.trim($slug, '/');
        $taken = PageRoute::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->where('path', $path)
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['slug' => 'Another page already uses that address. Choose a different one.']);
        }

        $localeIds = SiteLocale::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->where('enabled', true)
            ->orderByRaw('locale_id = ? desc', [$site->default_locale_id])
            ->orderBy('locale_id')
            ->pluck('locale_id');

        return DB::transaction(function () use ($organization, $actor, $site, $title, $french, $path, $sections, $localeIds): Page {
            $page = Page::create([
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'parent_id' => null,
                'kind' => 'page',
                'internal_name' => mb_substr(trim($title), 0, 180),
                'template' => 'custom',
                'author_id' => $actor->id,
            ]);

            $tags = Locale::query()->whereIn('id', $localeIds)->pluck('tag', 'id');

            foreach ($localeIds as $localeId) {
                $route = PageRoute::create([
                    'organization_id' => $organization->id,
                    'site_id' => $site->id,
                    'page_id' => $page->id,
                    'locale_id' => $localeId,
                    'path' => $path,
                ]);
                $language = PageBuilderBlocks::language((string) ($tags[$localeId] ?? ''));
                $heading = $language === 'fr' && $french !== null && trim($french) !== '' ? $french : $title;
                $this->save->handle($organization, $actor, $route, $heading, null, PageBuilderBlocks::toBlocks($sections, $language ?? 'en'));
            }

            $this->audit->record($organization, $actor, 'page.created', 'page', $page->id, ['path' => $path]);

            return $page;
        });
    }
}
