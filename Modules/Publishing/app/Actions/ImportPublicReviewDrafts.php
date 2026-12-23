<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Support\PageBuilderBlocks;

/** First-time editorial draft import. Never publishes or overwrites an existing draft. */
final class ImportPublicReviewDrafts
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly SaveDraftRevision $drafts,
    ) {}

    /** @param array<string, mixed> $manifest */
    public function handle(Organization $organization, Membership $actor, Site $site, array $manifest, bool $apply): string
    {
        if ($organization->slug !== 'elcomware-studio'
            || $site->organization_id !== $organization->id
            || $site->hostname !== 'elcomware.com'
            || $actor->organization_id !== $organization->id
            || ! $this->access->hasPermission($actor->user, $organization, 'publishing.manage')) {
            throw new DomainException('An explicit active editor and the configured Elcomware website are required.');
        }
        $entries = $this->entries($manifest);

        return DB::transaction(function () use ($organization, $actor, $site, $entries, $apply): string {
            if ($apply) {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'publishing.manage');
                Site::query()->where('organization_id', $organization->id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
            }
            $firstSiteId = Site::query()->where('organization_id', $organization->id)->orderBy('id')->value('id');
            if ((int) $firstSiteId !== $site->id) {
                throw new DomainException('Select the organisation’s primary website.');
            }
            // Refuse ambiguous regional variants instead of silently choosing one.
            $locales = [];
            foreach (SiteLocale::query()->where('organization_id', $organization->id)->where('site_id', $site->id)
                ->where('enabled', true)->with('locale')->get() as $siteLocale) {
                $language = CmsEntries::langOf($siteLocale->locale->tag);
                if ($language !== null) {
                    if (isset($locales[$language])) {
                        throw new DomainException('Exactly one enabled English and one French locale are required.');
                    }
                    $locales[$language] = $siteLocale->locale_id;
                }
            }
            if (! isset($locales['en'], $locales['fr'])) {
                throw new DomainException('Enable English and French on the target website first.');
            }

            $routes = PageRoute::query()->where('organization_id', $organization->id)->where('site_id', $site->id)
                ->whereIn('path', array_keys($entries))->with(['page', 'versions.blocks'])->get();
            $pageCount = Page::query()->where('organization_id', $organization->id)->where('site_id', $site->id)->count();
            if ($pageCount !== 0 || $routes->isNotEmpty()) {
                // First import only: a partial or previously authored site needs editor review.
                if ($pageCount !== count($entries) || $routes->count() !== count($entries) * 2) {
                    throw new DomainException('Existing editorial routes need review; nothing was imported.');
                }
                foreach ($entries as $path => $entry) {
                    $pair = $routes->where('path', $path)->values();
                    if ($pair->count() !== 2 || $pair->pluck('page_id')->unique()->count() !== 1
                        || $pair->first()->page->kind !== $entry['kind']
                        || $pair->first()->page->template !== $entry['template']) {
                        throw new DomainException('Existing editorial routes need review; nothing was imported.');
                    }
                    foreach (CmsEntries::LANGS as $lang) {
                        $route = $pair->firstWhere('locale_id', $locales[$lang]);
                        $version = $route?->versions->count() === 1 ? $route->versions->first() : null;
                        $expected = CmsEntries::fields($entry['content'], $lang);
                        $actual = $version->fields ?? [];
                        ksort($expected);
                        ksort($actual);
                        if ($version === null || $version->status !== 'draft' || $version->published_at !== null
                            || $version->title !== $entry['content'][$lang]['title']
                            || $version->description !== $entry['content'][$lang]['summary']
                            || $actual !== $expected || ! $this->matchesInitialBlocks($version, $path)) {
                            throw new DomainException('An existing draft differs; review it in the editor.');
                        }
                    }
                }

                return 'unchanged';
            }
            if (! $apply) {
                return 'ready';
            }

            foreach ($entries as $path => $entry) {
                $page = Page::create([
                    'organization_id' => $organization->id,
                    'site_id' => $site->id,
                    'parent_id' => null,
                    'kind' => $entry['kind'],
                    'template' => $entry['template'],
                    'internal_name' => $entry['content']['en']['title'],
                    'author_id' => $actor->id,
                ]);
                foreach (CmsEntries::LANGS as $lang) {
                    $route = PageRoute::create([
                        'organization_id' => $organization->id,
                        'site_id' => $site->id,
                        'page_id' => $page->id,
                        'locale_id' => $locales[$lang],
                        'path' => $path,
                    ]);
                    $copy = $entry['content'][$lang];
                    $this->drafts->handle($organization, $actor, $route, $copy['title'], $copy['summary'], $this->initialBlocks($path), CmsEntries::fields($entry['content'], $lang));
                }
                $this->audit->record($organization, $actor, 'page.created', 'page', $page->id, ['path' => $path, 'source' => 'launch-content-review']);
            }

            return 'created';
        });
    }

    /** @return list<array{kind: string, settings: array<string, mixed>, body: array<string, mixed>}> */
    private function initialBlocks(string $path): array
    {
        if ($path !== '/') {
            return [];
        }

        // The authored home layout must be explicit: publishing an empty
        // version otherwise hides every default section on the public page.
        $sections = array_map(static fn (string $section): array => [
            'id' => $section, 'kind' => 'built-in', 'section' => $section, 'visible' => true,
        ], ['hero', 'band', 'story', 'services', 'tools', 'journal']);

        return PageBuilderBlocks::toBlocks($sections, null);
    }

    private function matchesInitialBlocks(PageVersion $version, string $path): bool
    {
        $expected = $this->initialBlocks($path);
        if ($version->blocks->count() !== count($expected)) {
            return false;
        }
        foreach ($version->blocks as $position => $block) {
            $settings = (array) $block->settings;
            $wanted = $expected[$position];
            ksort($settings);
            ksort($wanted['settings']);
            if ($block->position !== $position || $block->kind !== $wanted['kind']
                || $settings !== $wanted['settings'] || (array) $block->body !== $wanted['body']
                || $block->media_id !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, array{kind: string, template: string, content: array<string, mixed>}>
     */
    private function entries(array $manifest): array
    {
        $home = $manifest['home'];
        $content = ['image' => 'studio', 'icon' => 'home', 'service' => 'unsure'];
        foreach (CmsEntries::LANGS as $lang) {
            $copy = $home[$lang];
            $content[$lang] = [
                'title' => $copy['title'],
                'summary' => $copy['tagline'],
                'body' => $copy['approachIntro'],
            ];
        }
        $entries = ['/' => ['kind' => 'landing', 'template' => 'front', 'content' => $content]];
        foreach (['identity', 'technology', 'environment'] as $index => $service) {
            $content = ['image' => $service, 'icon' => ['palette', 'code', 'armchair'][$index], 'service' => $service, 'category' => $service];
            foreach (CmsEntries::LANGS as $lang) {
                $card = $home[$lang]['cards'][$index];
                $content[$lang] = ['title' => $card['title'], 'summary' => $card['text'], 'body' => implode("\n", array_map(fn (string $line): string => '- '.$line, $card['bullets']))];
            }
            $entries['/services/'.$service] = ['kind' => 'service', 'template' => 'service', 'content' => $content];
        }

        return $entries;
    }
}
