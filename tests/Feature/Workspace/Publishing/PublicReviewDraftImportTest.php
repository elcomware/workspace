<?php

use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\SyncSiteLocale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

it('previews, drafts, and repeats the reviewed Elcomware content without publishing or duplicating records', function (): void {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $defaults = [
        'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ];
    $en = app(CreateLocale::class)->handle($org, $member, ['tag' => 'en'] + $defaults);
    $fr = app(CreateLocale::class)->handle($org, $member, ['tag' => 'fr'] + $defaults);
    $site = app(CreateSite::class)->handle($org, $member, ['hostname' => 'elcomware.com', 'default_locale_id' => $en->id, 'name' => 'Elcomware']);
    app(SyncSiteLocale::class)->handle($org, $member, $site, $fr->id, true);
    $arguments = ['membership' => $member->id, 'site' => $site->id];
    $sha = '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c';
    $this->artisan('workspace:import-public-review-drafts', $arguments)
        ->expectsOutputToContain('Ready to create four bilingual editorial drafts. No writes made.')
        ->assertSuccessful();
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['--apply-drafts' => true])
        ->expectsOutputToContain('The exact manifest fingerprint is required to apply drafts.')
        ->assertFailed();
    expect(Page::query()->where('organization_id', $org->id)->count())->toBe(0);
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['--apply-drafts' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('Created four bilingual editorial drafts. Nothing published.')
        ->assertSuccessful();
    $routes = PageRoute::query()->where('organization_id', $org->id)->orderBy('id')->get(['id', 'path', 'locale_id', 'page_id']);
    $drafts = PageVersion::query()->where('organization_id', $org->id)->orderBy('id')->get();
    expect(Page::query()->where('organization_id', $org->id)->count())->toBe(4)
        ->and($routes)->toHaveCount(8)
        ->and($routes->pluck('path')->unique()->values()->all())->toBe(['/', '/services/identity', '/services/technology', '/services/environment'])
        ->and($drafts)->toHaveCount(8)
        ->and($drafts->pluck('status')->unique()->all())->toBe(['draft'])
        ->and(app(PublishedWebsite::class)->entries($org->id))->toBe([]);
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['--apply-drafts' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('Exact reviewed drafts already exist. No writes made.')
        ->assertSuccessful();
    expect(PageVersion::query()->where('organization_id', $org->id)->orderBy('id')->get()->toArray())->toBe($drafts->toArray());
    $firstHomeBlock = $drafts->first()->blocks()->firstOrFail();
    expect($firstHomeBlock->kind)->toBe('hero')
        ->and($drafts->first()->blocks()->count())->toBe(6);
    $settings = $firstHomeBlock->settings;
    $firstHomeBlock->update(['settings' => array_replace($settings, ['hidden' => true])]);
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['--apply-drafts' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('An existing draft differs; review it in the editor.')
        ->assertFailed();
    expect($firstHomeBlock->fresh()->settings['hidden'])->toBeTrue();
    $firstHomeBlock->update(['settings' => $settings]);
    $drafts->first()->update(['title' => 'Editor changed draft title']);
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['--apply-drafts' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('An existing draft differs; review it in the editor.')
        ->assertFailed();
    expect($drafts->first()->fresh()->title)->toBe('Editor changed draft title')
        ->and(PageVersion::query()->where('organization_id', $org->id)->count())->toBe(8);
});
