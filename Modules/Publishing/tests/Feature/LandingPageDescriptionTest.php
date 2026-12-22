<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\SyncSiteLocale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('keeps localized landing descriptions draft-only until publication and supports independent omission and clearing', function (): void {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $outsider = User::factory()->create();
    $directory = app(OrganizationProvisioning::class);
    $org = $directory->bootstrap($owner, 'Synthetic Landing Studio', 'synthetic-landing');
    $other = $directory->bootstrap($outsider, 'Outside Studio', 'outside-landing');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $directory->addMember($org, $reader, 'Reader', 'member', $actor);
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://public.example.test']);
    $fields = ['direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome', 'decimal_mark' => '.',
        'group_mark' => ',', 'precision_digits' => 0, 'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%'];
    $en = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'en-GB'] + $fields);
    $fr = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'fr-TG'] + $fields);
    $enUS = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'en-US'] + $fields);
    $ar = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'ar', 'direction' => 'rtl'] + $fields);
    $site = app(CreateSite::class)->handle($org, $actor, [
        'hostname' => 'synthetic-landing.example.test', 'default_locale_id' => $en->id, 'name' => 'Synthetic site',
    ]);
    foreach ([$fr, $enUS, $ar] as $locale) {
        app(SyncSiteLocale::class)->handle($org, $actor, $site, $locale->id, true);
    }
    $blocks = [
        ['id' => 'intro', 'kind' => 'text', 'visible' => true, 'en' => ['title' => 'Explore a workshop'], 'fr' => ['title' => 'Découvrez un atelier']],
        ['id' => 'contact', 'kind' => 'callout', 'visible' => true, 'href' => '/en/contact/', 'en' => ['action' => 'Contact us'], 'fr' => ['action' => 'Contactez-nous']],
    ];
    $base = "/work/{$org->slug}/publishing";
    actingAs($owner);
    post($base.'/page-builder/pages', [
        'title' => 'Explore a workshop', 'french' => 'Découvrez un atelier', 'slug' => 'synthetic-workshop', 'blocks' => $blocks,
    ])->assertRedirect();
    $page = Page::query()->where('organization_id', $org->id)->sole();
    $endpoint = "{$base}/page-builder/pages/{$page->id}";
    $englishUS = PageRoute::query()->where('page_id', $page->id)->where('locale_id', $enUS->id)->sole();
    $englishUS->versions()->firstOrFail()->update(['description' => 'Preserved US English description']);
    $arabic = PageRoute::query()->where('page_id', $page->id)->where('locale_id', $ar->id)->sole();
    $arabic->versions()->firstOrFail()->update(['description' => 'Preserved Arabic description']);
    $payload = ['title' => ['en' => 'Explore a workshop', 'fr' => 'Découvrez un atelier'], 'blocks' => $blocks];

    post($endpoint.'/draft', $payload + ['description' => ['en' => 'Synthetic English summary', 'fr' => 'Résumé français']])->assertSessionHasNoErrors();
    get($base.'?view=pages&page='.$page->id)->assertInertia(fn ($p) => $p
        ->where('pageBuilder.pages.0.draft.description', ['en' => 'Synthetic English summary', 'fr' => 'Résumé français'])
        ->where('pageBuilder.pages.0.live', null));
    get('/en/page/?slug=synthetic-workshop')->assertNotFound();
    expect($englishUS->versions()->firstOrFail()->description)->toBe('Preserved US English description');

    post($endpoint.'/draft', $payload + ['description' => ['fr' => 'Résumé français révisé']])->assertSessionHasNoErrors();
    post($endpoint.'/publish', $payload)->assertSessionHasNoErrors();
    foreach (['en' => 'Synthetic English summary', 'fr' => 'Résumé français révisé'] as $lang => $summary) {
        get("/{$lang}/page/?slug=synthetic-workshop")->assertOk()->assertInertia(fn ($p) => $p
            ->component('site/studio-page')
            ->where('article.description', $summary)
            ->where('article.blocks.1.href', '/en/contact/'));
    }

    $enRoute = PageRoute::query()->where('page_id', $page->id)->where('locale_id', $en->id)->sole();
    $published = $enRoute->versions()->where('status', 'published')->firstOrFail();
    $publishedUS = $englishUS->versions()->where('status', 'published')->firstOrFail();
    post($endpoint.'/draft', $payload + ['description' => ['en' => null]])->assertSessionHasNoErrors();
    get($base.'?view=pages&page='.$page->id)->assertInertia(fn ($p) => $p
        ->where('pageBuilder.pages.0.draft.description', ['en' => '', 'fr' => 'Résumé français révisé'])
        ->where('pageBuilder.pages.0.live.description.en', 'Synthetic English summary'));
    expect($enRoute->versions()->firstOrFail()->description)->toBeNull()
        ->and($published->fresh()->description)->toBe('Synthetic English summary')
        ->and($arabic->versions()->firstOrFail()->description)->toBe('Preserved Arabic description')
        ->and($englishUS->versions()->firstOrFail()->description)->toBe('Preserved US English description')
        ->and($publishedUS->fresh()->description)->toBe('Preserved US English description');

    $snapshot = PageVersion::query()->orderBy('id')->pluck('description', 'id')->all();
    post($endpoint.'/draft', $payload + ['description' => ['en' => str_repeat('a', 321), 'ar' => 'Unsupported']])->assertSessionHasErrors('description.en');
    actingAs($reader);
    post($endpoint.'/draft', $payload + ['description' => ['en' => 'Unauthorized']])->assertForbidden();
    actingAs($outsider);
    post("/work/{$other->slug}/publishing/page-builder/pages/{$page->id}/draft", $payload + ['description' => ['en' => 'Other tenant']])->assertNotFound();
    expect(PageVersion::query()->orderBy('id')->pluck('description', 'id')->all())->toBe($snapshot);
});
