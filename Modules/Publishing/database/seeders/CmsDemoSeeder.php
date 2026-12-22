<?php

namespace Modules\Publishing\Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;

/**
 * Idempotent demo content for the website CMS (organisation elcomware-studio):
 * the prototype's homepage, story, services, showcases and articles, published
 * in English (en-GB) and French (fr-TG). Existing revisions are never overwritten.
 */
class CmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $site = $organization === null ? null : Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($organization === null || $site === null) {
            return;
        }
        $author = Membership::query()->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();
        $locales = [
            'en' => Locale::query()->where('organization_id', $organization->id)->where('tag', 'en-GB')->first(),
            'fr' => Locale::query()->where('organization_id', $organization->id)->where('tag', 'fr-TG')->first(),
        ];
        if ($locales['en'] === null || $locales['fr'] === null) {
            return;
        }

        /** @var list<array{id: string, kind: string, published: array<string, mixed>, updated: string}> $entries */
        $entries = json_decode((string) file_get_contents(__DIR__.'/data/cms-entries.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($entries as $entry) {
            $content = $entry['published'];
            if ($entry['kind'] === 'home') {
                $page = Page::query()
                    ->where('organization_id', $organization->id)
                    ->where('site_id', $site->id)
                    ->where('kind', 'landing')
                    ->where('template', 'front')
                    ->orderBy('id')
                    ->first();
            } else {
                $page = Page::query()->firstOrCreate([
                    'organization_id' => $organization->id,
                    'site_id' => $site->id,
                    'kind' => $entry['kind'],
                    'internal_name' => $content['en']['title'],
                ], [
                    'template' => $entry['kind'],
                    'author_id' => $author->id,
                ]);
            }
            if ($page === null) {
                continue;
            }

            $path = match ($entry['kind']) {
                'home' => '/',
                'story' => '/our-story',
                'service' => '/services/'.$entry['id'],
                'work' => '/work/'.$entry['id'],
                default => '/journal/'.$entry['id'],
            };

            foreach ($locales as $lang => $locale) {
                $route = PageRoute::query()->firstOrCreate([
                    'organization_id' => $organization->id,
                    'page_id' => $page->id,
                    'locale_id' => $locale->id,
                ], [
                    'site_id' => $site->id,
                    'path' => $path,
                ]);

                $fields = CmsEntries::fields($content, $lang);
                $live = PageVersion::query()
                    ->where('organization_id', $organization->id)
                    ->where('route_id', $route->id)
                    ->where('status', 'published')
                    ->first();

                if ($live === null && ! PageVersion::query()->where('route_id', $route->id)->exists()) {
                    PageVersion::create([
                        'organization_id' => $organization->id,
                        'route_id' => $route->id,
                        'revision' => 1,
                        'title' => $content[$lang]['title'],
                        'description' => $content[$lang]['summary'],
                        'status' => 'published',
                        'published_at' => $entry['updated'],
                        'author_id' => $author->id,
                        'review_id' => null,
                        'fields' => $fields,
                    ]);
                } elseif ($live !== null && $live->fields === null) {
                    // The base demo seeder publishes the homepage without CMS fields.
                    $live->update([
                        'title' => $content[$lang]['title'],
                        'description' => $content[$lang]['summary'],
                        'fields' => $fields,
                    ]);
                }
            }
        }
    }
}
