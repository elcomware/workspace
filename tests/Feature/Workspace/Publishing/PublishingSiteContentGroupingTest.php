<?php

namespace Tests\Feature\Workspace\Publishing;

use App\Contracts\Media\MediaSlot;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Publishing\ContentItem;
use App\Contracts\Publishing\SiteContent;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Marketing\Services\MarketingDashboardData;
use Tests\TestCase;

final class PublishingSiteContentGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_version_grouping_preserves_live_locale_values_revision_order_and_scope(): void
    {
        [$org, $actor, $site, $locales] = $this->fixture('read-content');
        [$foreign, $foreignActor, $foreignSite, $foreignLocales] = $this->fixture('foreign-content');
        $article = $this->page($org, $actor, $site, 'article', 'Article');
        $landing = $this->page($org, $actor, $site, 'landing', 'Landing');
        $empty = $this->page($org, $actor, $site, 'landing', 'No versions');
        $decoy = $this->page($foreign, $foreignActor, $foreignSite, 'article', 'Private other tenant');
        $en = $this->route($org, $site, $article, $locales['en'], '/article-en');
        $fr = $this->route($org, $site, $article, $locales['fr'], '/article-fr');
        $draft = $this->route($org, $site, $landing, $locales['en'], '/draft');
        $outside = $this->route($foreign, $foreignSite, $decoy, $foreignLocales['en'], '/private');
        foreach ([
            [$en, 5, 'draft', 'New EN draft', '2026-05-05'],
            [$draft, 4, 'draft', 'Newest landing', '2026-05-04'],
            [$fr, 4, 'published', 'Live FR', '2026-05-04'],
            [$en, 3, 'published', 'Live EN', '2026-05-03'],
            [$draft, 1, 'draft', 'Old landing', '2026-05-01'],
            [$fr, 6, 'draft', '', '2026-05-06'],
            [$en, 1, 'archived', 'Old EN', '2026-05-01'],
        ] as [$route, $revision, $status, $title, $date]) {
            $this->version($org, $actor, $route, $revision, $status, $title, $date);
        }
        $this->version($foreign, $foreignActor, $outside, 99, 'published', 'Tenant decoy', '2026-05-31');
        $items = collect(app(SiteContent::class)->contentItems($org->id))->keyBy('id');
        $this->assertCount(3, $items);
        $a = $items->get($article);
        $this->assertInstanceOf(ContentItem::class, $a);
        $this->assertSame('article', $a->kind);
        $this->assertTrue($a->published);
        $this->assertSame('Live EN', $a->titleFor('en'));
        $this->assertSame('Live FR', $a->titleFor('fr'));
        $this->assertSame('Live EN', $a->titleFor('pt'));
        $this->assertSame('Summary Live EN', $a->summaryFor('en'));
        $this->assertSame('Summary Live FR', $a->summaryFor('fr'));
        $this->assertSame('Body Live EN', $a->bodyFor('en'));
        $this->assertSame('Body Live FR', $a->bodyFor('fr'));
        $this->assertSame('site.image.identity', $a->publishedImageKeyFor('en'));
        $this->assertSame('site.image.technology', $a->publishedImageKeyFor('fr'));
        $this->assertSame('site.image.identity', $a->publishedImageKeyFor('pt'));
        $this->assertSame('/article-fr', $a->publicPath);
        $this->assertStringStartsWith('2026-05-06', $a->updatedAt);
        $b = $items->get($landing);
        $this->assertInstanceOf(ContentItem::class, $b);
        $this->assertFalse($b->published);
        $this->assertNull($b->publicPath);
        $this->assertNull($b->publishedImageKeyFor('fr'));
        $this->assertSame('Newest landing', $b->titleFor('fr'));
        $this->assertSame('No versions', $items->get($empty)?->title);
        $this->assertFalse($items->has($decoy));
        $slots = \Mockery::mock(MediaSlots::class);
        $slots->shouldReceive('all')->once()->with($org->id)->andReturn([
            'site.image.technology' => new MediaSlot('site.image.technology', '/public-technology.webp', 'image/webp'),
            'site.image.console' => new MediaSlot('site.image.console', '/draft-decoy.webp', 'image/webp'),
        ]);
        $this->app->instance(MediaSlots::class, $slots);
        $previousLocale = app()->getLocale();
        app()->setLocale('fr');
        try {
            $dashboard = app(MarketingDashboardData::class)->forOrganization($org, $actor);
            $this->assertSame([$article], array_column($dashboard['articles'], 'id'));
            $this->assertSame('Live FR', $dashboard['articles'][0]['title']);
            $this->assertSame('/public-technology.webp', $dashboard['articles'][0]['thumbnail']);
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    /** @return array{Organization, Membership, int, array<string,int>} */
    private function fixture(string $slug): array
    {
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Content QA', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $locales = [];
        foreach (['en', 'fr'] as $tag) {
            $locales[$tag] = (int) DB::table('locales')->insertGetId(['organization_id' => $org->id, 'tag' => $tag, 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'UTC', 'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0, 'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%']);
        }
        $site = (int) DB::table('sites')->insertGetId(['organization_id' => $org->id, 'hostname' => $slug.'.example', 'default_locale_id' => $locales['en'], 'name' => 'Content QA', 'contacts' => '{}', 'social_links' => '{}']);
        foreach ($locales as $locale) {
            DB::table('site_locales')->insert(['organization_id' => $org->id, 'site_id' => $site, 'locale_id' => $locale, 'enabled' => true]);
        }

        return [$org, $actor, $site, $locales];
    }

    private function page(Organization $org, Membership $actor, int $site, string $kind, string $name): int
    {
        return (int) DB::table('pages')->insertGetId(['organization_id' => $org->id, 'site_id' => $site, 'kind' => $kind, 'internal_name' => $name, 'template' => 'default', 'author_id' => $actor->id, 'updated_at' => '2026-05-01']);
    }

    private function route(Organization $org, int $site, int $page, int $locale, string $path): int
    {
        return (int) DB::table('page_routes')->insertGetId(['organization_id' => $org->id, 'site_id' => $site, 'page_id' => $page, 'locale_id' => $locale, 'path' => $path]);
    }

    private function version(Organization $org, Membership $actor, int $route, int $revision, string $state, string $title, string $date): void
    {
        $image = match ($title) {
            'Live EN' => 'identity',
            'Live FR' => 'technology',
            default => 'console',
        };
        DB::table('page_versions')->insert(['organization_id' => $org->id, 'route_id' => $route, 'revision' => $revision, 'status' => $state, 'author_id' => $actor->id, 'title' => $title, 'description' => 'Summary '.$title, 'fields' => json_encode(['body' => 'Body '.$title, 'image' => $image], JSON_THROW_ON_ERROR), 'updated_at' => $date]);
    }
}
