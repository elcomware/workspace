<?php

namespace Modules\Publishing\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Support\PageBuilderBlocks;
use Modules\Publishing\Support\PageBuilderOfferCta;

/**
 * Saves the page builder's layout as a draft revision of every locale route
 * of a page (SaveDraftRevision), and optionally publishes those drafts
 * (PublishPageVersion). English and French get their own copy; other locales
 * (Arabic) keep their wording per section and follow the new order, visibility
 * and design. The version title/description stay the page's title/summary.
 */
final class SavePageLayout
{
    public function __construct(
        private readonly SaveDraftRevision $save,
        private readonly PageBuilderOfferCta $offerCta,
        private readonly PublishPageVersion $publish,
    ) {}

    /**
     * @param  array{en: string, fr?: string|null}|null  $title  null keeps the current titles (template pages)
     * @param  list<array<string, mixed>>  $sections
     * @return list<PageVersion>
     */
    public function handle(
        Organization $organization,
        Membership $actor,
        Page $page,
        ?array $title,
        array $sections,
        bool $publish,
    ): array {
        abort_unless($page->organization_id === $organization->id, 404);
        $this->offerCta->validate($organization, $page->site_id, $page->template, $sections);

        return DB::transaction(function () use ($organization, $actor, $page, $title, $sections, $publish): array {
            $routes = PageRoute::query()
                ->where('organization_id', $organization->id)
                ->where('page_id', $page->id)
                ->with(['locale:id,tag', 'versions.blocks'])
                ->orderBy('id')
                ->get();

            $versions = [];
            foreach ($routes as $route) {
                $language = PageBuilderBlocks::language($route->locale->tag ?? '');
                /** @var PageVersion|null $latest */
                $latest = $route->versions->first();

                $kept = [];
                foreach ($latest !== null ? $latest->blocks : [] as $position => $block) {
                    /** @var ContentBlock $block */
                    $kept[PageBuilderBlocks::key($block, $position)] = (array) $block->body;
                }

                $frTitle = $title !== null ? trim((string) ($title['fr'] ?? '')) : '';
                $heading = match (true) {
                    $title === null => $latest->title ?? '',
                    $language === 'en' => $title['en'],
                    $language === 'fr' => $frTitle !== '' ? $frTitle : $title['en'],
                    default => $latest->title ?? $title['en'],
                };
                if (trim($heading) === '') {
                    $heading = $title['en'] ?? $page->internal_name;
                }

                $version = $this->save->handle(
                    $organization,
                    $actor,
                    $route,
                    $heading,
                    $latest?->description,
                    PageBuilderBlocks::toBlocks($sections, $language, $kept),
                );

                if ($publish) {
                    $version = $this->publish->handle($organization, $actor, $version);
                }
                $versions[] = $version;
            }

            if ($title !== null && trim($title['en']) !== '') {
                $page->update(['internal_name' => mb_substr(trim($title['en']), 0, 180)]);
            }

            return $versions;
        });
    }
}
