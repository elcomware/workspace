<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Queries\PageBuilderScreenData;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('loads only the builder revisions and keeps the payload identical when older history grows', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic Builder', 'bounded-builder');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $locale = static fn (string $tag) => app(CreateLocale::class)->handle($org, $member, [
        'tag' => $tag, 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ]);
    $locales = ['en' => $locale('en-GB'), 'fr' => $locale('fr-TG'), 'pt' => $locale('pt-PT')];
    $site = app(CreateSite::class)->handle($org, $member, [
        'hostname' => 'bounded-builder.example.test', 'default_locale_id' => $locales['en']->id, 'name' => $org->name,
    ]);
    foreach (['fr', 'pt'] as $lang) {
        SiteLocale::query()->create([
            'organization_id' => $org->id, 'site_id' => $site->id, 'locale_id' => $locales[$lang]->id, 'enabled' => true,
        ]);
    }
    $page = Page::query()->create([
        'organization_id' => $org->id, 'site_id' => $site->id, 'kind' => 'page', 'internal_name' => 'Pricing',
        'template' => 'custom', 'author_id' => $member->id,
    ]);
    $routes = [];
    foreach ($locales as $lang => $record) {
        $routes[$lang] = PageRoute::query()->create([
            'organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id,
            'locale_id' => $record->id, 'path' => 'pricing',
        ]);
    }
    $revision = static function (string $lang, int $number, string $status, string $updated) use ($org, $member, $routes): void {
        $title = "{$lang} {$status} {$number}";
        $v = PageVersion::query()->create([
            'organization_id' => $org->id, 'route_id' => $routes[$lang]->id,
            'revision' => $number, 'status' => $status, 'title' => $title, 'description' => "{$title} summary",
            'published_at' => $status === 'published' ? $updated : null, 'author_id' => $member->id,
        ]);
        $v->forceFill(['updated_at' => $updated])->save();
        ContentBlock::query()->create([
            'organization_id' => $org->id, 'version_id' => $v->id, 'position' => 0,
            'kind' => 'text', 'settings' => ['key' => 'intro'], 'body' => ['heading' => $title, 'text' => str_repeat("{$title} ", 40)],
        ]);
    };
    foreach (['en', 'fr'] as $lang) {
        $revision($lang, 90, 'published', '2026-10-01T12:00:00Z');
        $revision($lang, 100, 'review', '2026-10-02T12:00:00Z');
    }
    // Preserve the true update timestamp even when it belongs to a locale the builder doesn't edit.
    $revision('pt', 100, 'archived', '2026-10-05T12:00:00Z');

    $hydrated = ['versions' => 0, 'blocks' => 0];
    Event::listen('eloquent.retrieved: '.PageVersion::class, function () use (&$hydrated): void {
        $hydrated['versions']++;
    });
    Event::listen('eloquent.retrieved: '.ContentBlock::class, function () use (&$hydrated): void {
        $hydrated['blocks']++;
    });

    $query = app(PageBuilderScreenData::class);
    $small = $query->forOrganization($org, $member);
    $smallHydrated = $hydrated;
    $entry = $small['pages'][0];
    expect($small['creationState'])->toBe('ready')
        ->and($entry['draft']['title'])->toBe(['en' => 'en review 100', 'fr' => 'fr review 100'])
        ->and($entry['live']['title'])->toBe(['en' => 'en published 90', 'fr' => 'fr published 90'])
        ->and($entry['summary']['fr']['title'])->toBe('fr published 90')
        ->and($entry['draft']['blocks'][0]['en']['title'])->toBe('en review 100')
        ->and($entry['draft']['blocks'][0]['fr']['title'])->toBe('fr review 100')
        ->and($entry['updated'])->toBe('2026-10-05T12:00:00.000000Z');

    foreach (['en', 'fr', 'pt'] as $lang) {
        foreach (range(1, 70) as $number) {
            $revision($lang, $number, 'archived', '2026-09-10T12:00:00Z');
        }
    }
    expect(PageVersion::query()->where('organization_id', $org->id)->count())->toBe(215);
    $hydrated = ['versions' => 0, 'blocks' => 0];
    expect($query->forOrganization($org, $member))->toBe($small)
        ->and($hydrated)->toBe($smallHydrated)
        ->and($hydrated)->toBe(['versions' => 5, 'blocks' => 5]);

    PageVersion::query()->where('route_id', $routes['fr']->id)->where('revision', 1)
        ->update(['updated_at' => '2026-10-07T12:00:00Z']);
    $small['pages'][0]['updated'] = '2026-10-07T12:00:00.000000Z';
    $hydrated = ['versions' => 0, 'blocks' => 0];
    expect($query->forOrganization($org, $member))->toBe($small)
        ->and($hydrated)->toBe($smallHydrated);
});
