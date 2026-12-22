<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Queries\CmsScreenData;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('does not hydrate hidden CMS history and keeps its exact paired publications', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic Builder', 'bounded-cms');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $locale = static fn (string $tag) => app(CreateLocale::class)->handle($org, $member, [
        'tag' => $tag, 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ]);
    $locales = ['en' => $locale('en-GB'), 'fr' => $locale('fr-TG'), 'pt' => $locale('pt-PT')];
    $site = app(CreateSite::class)->handle($org, $member, [
        'hostname' => 'bounded-cms.example.test', 'default_locale_id' => $locales['en']->id, 'name' => $org->name,
    ]);
    foreach (['fr', 'pt'] as $lang) {
        SiteLocale::query()->create([
            'organization_id' => $org->id, 'site_id' => $site->id, 'locale_id' => $locales[$lang]->id, 'enabled' => true,
        ]);
    }
    $page = Page::query()->create([
        'organization_id' => $org->id, 'site_id' => $site->id, 'kind' => 'service', 'internal_name' => 'Pricing',
        'template' => 'custom', 'author_id' => $member->id,
    ]);
    $page->forceFill(['updated_at' => '2026-09-01T12:00:00Z'])->save();
    $routes = [];
    foreach ($locales as $lang => $record) {
        $routes[$lang] = PageRoute::query()->create([
            'organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id,
            'locale_id' => $record->id, 'path' => '/pricing',
        ]);
    }

    $revision = static function (string $lang, int $number, string $status, bool $everPublished, string $updated) use ($org, $member, $routes): void {
        $title = "{$lang} {$status} {$number}";
        $version = PageVersion::query()->create([
            'organization_id' => $org->id, 'route_id' => $routes[$lang]->id, 'revision' => $number, 'status' => $status,
            'title' => $title, 'description' => "{$title} summary", 'fields' => ['body' => "{$title} body"],
            'published_at' => $everPublished ? '2026-09-10T12:00:00Z' : null, 'author_id' => $member->id,
        ]);
        $version->forceFill(['updated_at' => $updated])->save();
    };
    foreach (['en', 'fr'] as $lang) {
        $revision($lang, 90, 'published', true, '2026-10-01T12:00:00Z');
        $revision($lang, 100, 'review', false, '2026-10-02T12:00:00Z');
        $revision($lang, 89, 'archived', false, '2026-10-03T12:00:00Z');
        foreach (range(80, $lang === 'en' ? 87 : 83) as $number) {
            $revision($lang, $number, 'archived', true, '2026-09-10T12:00:00Z');
        }
    }
    $revision('pt', 100, 'review', false, '2026-11-01T12:00:00Z');
    $read = app(CmsScreenData::class);
    $hydrated = 0;
    Event::listen('eloquent.retrieved: '.PageVersion::class, function () use (&$hydrated): void {
        $hydrated++;
    });
    $small = $read->forOrganization($org, $member);
    $visible = $small['entries'][0];
    expect($visible['draft']['en']['title'])->toBe('en review 100')
        ->and($visible['published']['fr']['title'])->toBe('fr published 90')
        ->and($visible['history'])->toHaveCount(8)
        ->and($visible['history'][0]['content']['en']['title'])->toBe('en archived 87')
        ->and($visible['history'][0]['content']['fr']['title'])->toBe('fr archived 83')
        ->and($visible['history'][7]['content']['en']['title'])->toBe('en archived 80')
        ->and($visible['history'][7]['content']['fr']['title'])->toBe('')
        ->and($visible['updated'])->toBe('2026-10-03T12:00:00+00:00')
        ->and(((array) $small['urls'])[$visible['id']])->toBe(['en' => '/site/bounded-cms/en-GB/pricing', 'fr' => '/site/bounded-cms/fr-TG/pricing']);

    foreach (range(1, 70) as $number) {
        $revision('en', $number, 'archived', true, '2026-09-10T12:00:00Z');
        // Older non-public French rows cannot fill the missing archive slots.
        $revision('fr', $number, 'archived', false, '2026-09-10T12:00:00Z');
    }
    $hydrated = 0;
    $large = $read->forOrganization($org, $member);
    expect($large['entries'])->toBe($small['entries'])
        ->and((array) $large['urls'])->toBe((array) $small['urls'])
        ->and($hydrated)->toBe(17);

    PageVersion::query()->where('route_id', $routes['en']->id)->where('revision', 1)
        ->update(['updated_at' => '2026-10-06T12:00:00Z']);
    $hydrated = 0;
    $small['entries'][0]['updated'] = '2026-10-06T12:00:00+00:00';
    expect($read->forOrganization($org, $member)['entries'])->toBe($small['entries'])
        ->and($hydrated)->toBe(17);
});
