<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

/** @return array{0: User, 1: Organization} */
function builderSite(): array
{
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Builder QA', 'builder-qa');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $en = app(CreateLocale::class)->handle($org, $actor, [
        'tag' => 'en', 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ]);
    app(CreateSite::class)->handle($org, $actor, [
        'hostname' => 'builder.example.org', 'default_locale_id' => $en->id, 'name' => 'Builder QA',
    ]);

    return [$user, $org];
}

/**
 * @param  array<string, mixed>  $over
 * @return array<string, mixed>
 */
function builderSection(string $id, array $over = []): array
{
    return array_merge([
        'id' => $id, 'kind' => 'text', 'visible' => true,
        'en' => ['title' => 'Hello', 'text' => 'Body', 'marker' => '', 'action' => '', 'alt' => ''],
        'fr' => ['title' => '', 'text' => '', 'marker' => '', 'action' => '', 'alt' => ''],
        'icon' => '', 'image' => '', 'href' => '', 'pattern' => 'none', 'tone' => 'paper', 'flipped' => false,
    ], $over);
}

it('saves section spacing, alignment and anchor with the draft and returns them to the builder', function () {
    [$user, $org] = builderSite();
    actingAs($user);
    $base = "/work/{$org->slug}/publishing";

    post("$base/page-builder/pages", [
        'title' => 'Pricing', 'slug' => 'pricing',
        'blocks' => [
            builderSection('one', ['spacing' => 'spacious', 'align' => 'center', 'anchor' => 'plans']),
            builderSection('two'),
        ],
    ])->assertRedirect();

    $page = Page::query()->where('organization_id', $org->id)->firstOrFail();
    $first = ContentBlock::query()->where('organization_id', $org->id)->orderBy('id')->firstOrFail();
    expect($first->settings)->toMatchArray(['spacing' => 'spacious', 'align' => 'center', 'anchor' => 'plans']);

    get("$base?view=pages&page={$page->id}")
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->where('pageBuilder.pages.0.draft.blocks.0.spacing', 'spacious')
            ->where('pageBuilder.pages.0.draft.blocks.0.align', 'center')
            ->where('pageBuilder.pages.0.draft.blocks.0.anchor', 'plans')
            ->where('pageBuilder.pages.0.draft.blocks.1.spacing', 'normal')
            ->where('pageBuilder.pages.0.draft.blocks.1.align', 'start')
            ->where('pageBuilder.pages.0.draft.blocks.1.anchor', '')
        );
});

it('reorders, duplicates, hides and removes sections through the draft endpoint and rejects bad settings', function () {
    [$user, $org] = builderSite();
    actingAs($user);
    $base = "/work/{$org->slug}/publishing";

    post("$base/page-builder/pages", [
        'title' => 'Journal', 'slug' => 'journal',
        'blocks' => [builderSection('a'), builderSection('b')],
    ])->assertRedirect();
    $page = Page::query()->where('organization_id', $org->id)->firstOrFail();

    // reorder + duplicate (new id) + hide
    post("$base/page-builder/pages/{$page->id}/draft", [
        'title' => ['en' => 'Journal'],
        'blocks' => [
            builderSection('b'),
            builderSection('a', ['visible' => false]),
            builderSection('a-copy', ['anchor' => 'copy']),
        ],
    ])->assertSessionHasNoErrors();

    get("$base?view=pages&page={$page->id}")->assertInertia(fn ($inertia) => $inertia
        ->where('pageBuilder.pages.0.draft.blocks.0.id', 'b')
        ->where('pageBuilder.pages.0.draft.blocks.1.id', 'a')
        ->where('pageBuilder.pages.0.draft.blocks.1.visible', false)
        ->where('pageBuilder.pages.0.draft.blocks.2.id', 'a-copy')
    );

    // an anchor must be a lower-case slug, spacing and alignment come from fixed lists
    post("$base/page-builder/pages/{$page->id}/draft", [
        'title' => ['en' => 'Journal'],
        'blocks' => [builderSection('b', ['anchor' => 'Bad Anchor!', 'spacing' => 'huge', 'align' => 'right'])],
    ])->assertSessionHasErrors(['blocks.0.anchor', 'blocks.0.spacing', 'blocks.0.align']);

    // publishing needs at least one visible section
    post("$base/page-builder/pages/{$page->id}/publish", [
        'title' => ['en' => 'Journal'],
        'blocks' => [builderSection('b', ['visible' => false])],
    ])->assertSessionHasErrors('blocks');
});

it('gives the menu builder locale tags that map to public /{lang}/{path} links', function () {
    [$user, $org] = builderSite();
    actingAs($user);
    $base = "/work/{$org->slug}/publishing";

    post("$base/page-builder/pages", [
        'title' => 'Services', 'slug' => 'services',
        'blocks' => [builderSection('one')],
    ])->assertRedirect();

    get("$base?view=menus")->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->where('menuBuilder.languages.0.tag', 'en')
        ->has('menuBuilder.pages')
    );
});

it('only sends the selected publishing workspace data including CMS entries for pages', function () {
    [$user, $org] = builderSite();
    actingAs($user);
    $base = "/work/{$org->slug}/publishing";
    $screens = [
        '' => ['cms'],
        '?view=unknown' => ['cms'],
        '?view=pages' => ['cms', 'pageBuilder'],
        '?view=menus' => ['menuBuilder'],
        '?view=locales' => ['localeBuilder'],
    ];
    foreach ($screens as $suffix => $present) {
        get($base.$suffix)->assertOk()->assertInertia(function ($inertia) use ($org, $present) {
            $inertia->where('organization.id', $org->id)
                ->where('capabilities.manage', true)->where('capabilities.publish', true)
                ->where('view', match ($present[0]) {
                    'menuBuilder' => 'menus',
                    'localeBuilder' => 'locales',
                    default => count($present) === 2 ? 'pages' : 'cms',
                });
            foreach (['cms', 'pageBuilder', 'menuBuilder', 'localeBuilder', 'locales', 'sites', 'pages', 'menus'] as $prop) {
                in_array($prop, $present, true) ? $inertia->has($prop) : $inertia->missing($prop);
            }

            return $inertia;
        });
    }
});
