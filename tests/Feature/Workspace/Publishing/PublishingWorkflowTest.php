<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreatePageWithDraft;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Actions\SaveMenuAndItems;
use Modules\Publishing\Actions\SavePageVersion;
use Modules\Publishing\Actions\SyncSiteLocale;
use Modules\Publishing\Services\HierarchyGuard;

it('installs all 12 publishing tables', function () {
    $tables = [
        'locales',
        'sites',
        'site_locales',
        'pages',
        'page_routes',
        'page_versions',
        'content_blocks',
        'menus',
        'menu_items',
        'resources',
        'questionnaires',
        'questions',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('manages drafts, atomic publication, rollback, and fallback locales', function () {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Publish Studio', 'publish-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $createLocale = app(CreateLocale::class);
    $en = $createLocale->handle($org, $actor, [
        'tag' => 'en',
        'direction' => 'ltr',
        'currency' => 'XOF',
        'timezone' => 'Africa/Lome',
        'decimal_mark' => '.',
        'group_mark' => ',',
        'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy',
        'percent_pattern' => '#%',
    ]);
    $fr = $createLocale->handle($org, $actor, [
        'tag' => 'fr',
        'direction' => 'ltr',
        'currency' => 'XOF',
        'timezone' => 'Africa/Lome',
        'decimal_mark' => ',',
        'group_mark' => ' ',
        'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy',
        'percent_pattern' => '#%',
        'fallback_id' => $en->id,
    ]);

    // Loop detection on fallback chain
    $en->update(['fallback_id' => $fr->id]);
    expect(app(HierarchyGuard::class)->localeFallbackCreatesCycle($org, $en->id, $fr->id))->toBeTrue();
    $en->update(['fallback_id' => null]);

    $site = app(CreateSite::class)->handle($org, $actor, [
        'hostname' => 'publish.example.org',
        'default_locale_id' => $en->id,
        'name' => 'Publish Example',
    ]);
    app(SyncSiteLocale::class)->handle($org, $actor, $site, $fr->id, true);

    $v1 = app(CreatePageWithDraft::class)->handle($org, $actor, [
        'site_id' => $site->id,
        'locale_id' => $en->id,
        'kind' => 'page',
        'internal_name' => 'Home',
        'template' => 'home',
        'path' => '/',
        'title' => 'Welcome v1',
        'starter_body' => 'First version',
    ]);

    // Draft is not visible publicly
    $this->get("/site/{$org->slug}/en")->assertNotFound();

    // Publish v1 -> live on both en and fr fallback
    $publish = app(PublishPageVersion::class);
    $publish->handle($org, $actor, $v1);

    $this->get("/site/{$org->slug}/en")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('publishing/public-page')
            ->where('page.title', 'Welcome v1')
            ->where('usedFallback', false));

    $this->get("/site/{$org->slug}/fr")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('page.title', 'Welcome v1')
            ->where('usedFallback', true));

    // Save v2 draft -> public still serves v1
    $v2 = app(SavePageVersion::class)->handle($org, $actor, $v1->route, [
        'title' => 'Welcome v2',
        'block_text' => 'Second version',
    ]);
    $this->get("/site/{$org->slug}/en")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('page.title', 'Welcome v1'));

    // Publish v2 -> v1 becomes archived
    $publish->handle($org, $actor, $v2);
    expect($v1->fresh()?->status)->toBe('archived')
        ->and($v2->fresh()?->status)->toBe('published');

    // Rollback to v1
    $publish->handle($org, $actor, $v1->refresh());
    expect($v1->fresh()?->status)->toBe('published')
        ->and($v2->fresh()?->status)->toBe('archived');
});

it('enforces menu target exclusion and publishing permissions', function () {
    $owner = User::factory()->create();
    $volunteer = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Menu Org', 'menu-org', 'XOF');
    $ownerMember = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $volunteerMember = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $volunteer->id,
        'status' => 'active',
    ]);
    $volRole = Role::query()->where('organization_id', $org->id)->where('code', 'volunteer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $ownerMember, [
        'member_id' => $volunteerMember->id,
        'role_id' => $volRole->id,
    ]);

    $locale = app(CreateLocale::class)->handle($org, $ownerMember, [
        'tag' => 'en',
        'direction' => 'ltr',
        'currency' => 'XOF',
        'timezone' => 'Africa/Lome',
        'decimal_mark' => '.',
        'group_mark' => ',',
        'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy',
        'percent_pattern' => '#%',
    ]);
    $site = app(CreateSite::class)->handle($org, $ownerMember, [
        'hostname' => 'menu.example.org',
        'default_locale_id' => $locale->id,
        'name' => 'Menu Site',
    ]);
    $v1 = app(CreatePageWithDraft::class)->handle($org, $ownerMember, [
        'site_id' => $site->id,
        'locale_id' => $locale->id,
        'kind' => 'page',
        'internal_name' => 'About',
        'template' => 'standard',
        'path' => '/about',
        'title' => 'About Us',
    ]);

    $menuService = app(SaveMenuAndItems::class);
    $menu = $menuService->ensureMenu($org, $ownerMember, $site->id, $locale->id, 'header');

    expect(fn () => $menuService->addItem($org, $ownerMember, $menu, [
        'label' => 'Invalid dual target',
        'route_id' => $v1->route_id,
        'external_url' => 'https://example.org',
    ]))->toThrow(ValidationException::class);

    // Volunteer cannot publish
    $this->actingAs($volunteer)
        ->post("/work/{$org->slug}/publishing/versions/{$v1->id}/publish")
        ->assertForbidden();
});
