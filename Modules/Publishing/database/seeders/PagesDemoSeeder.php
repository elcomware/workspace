<?php

namespace Modules\Publishing\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;

/**
 * Idempotent demo rows for the Page builder (organisation elcomware-studio):
 * ensures the Homepage published revisions carry the prototype's 6 built-in
 * sections (hero, band, story, services, tools, journal) with stable keys.
 */
class PagesDemoSeeder extends Seeder
{
    private const HOME_SECTIONS = ['hero', 'band', 'story', 'services', 'tools', 'journal'];

    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $site = $organization === null ? null : Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($organization === null || $site === null) {
            return;
        }

        $home = Page::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->where('kind', 'landing')
            ->where('template', 'front')
            ->orderBy('id')
            ->first();

        if ($home === null) {
            return;
        }

        $routes = $home->routes()->with('versions.blocks')->get();

        foreach ($routes as $route) {
            /** @var PageVersion|null $version */
            $version = $route->versions->firstWhere('status', 'published') ?? $route->versions->first();
            if ($version === null) {
                continue;
            }

            $existing = $version->blocks->keyBy(function (ContentBlock $b): string {
                $settings = (array) $b->settings;
                $key = $settings['key'] ?? $settings['section'] ?? $b->kind;

                return is_string($key) ? $key : $b->kind;
            });

            if ($existing->count() >= count(self::HOME_SECTIONS)) {
                continue;
            }

            foreach (self::HOME_SECTIONS as $position => $section) {
                $block = $existing->get($section);
                if ($block instanceof ContentBlock) {
                    $settings = (array) $block->settings;
                    $settings['key'] = $section;
                    $settings['section'] = $section;
                    $settings['hidden'] = (bool) ($settings['hidden'] ?? false);
                    $block->update(['position' => $position, 'settings' => $settings]);
                } else {
                    ContentBlock::create([
                        'organization_id' => $organization->id,
                        'version_id' => $version->id,
                        'position' => $position,
                        'kind' => $section,
                        'settings' => [
                            'key' => $section,
                            'section' => $section,
                            'hidden' => false,
                            'pattern' => 'none',
                            'tone' => 'paper',
                        ],
                        'body' => [],
                    ]);
                }
            }
        }
    }
}
