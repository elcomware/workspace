<?php

use App\Contracts\Media\MediaSpaces;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

it('previews and prepares the first bilingual Elcomware site without publishing content', function (): void {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $arguments = ['membership' => $member->id];
    $this->artisan('workspace:prepare-public-site', $arguments)->expectsOutputToContain('Ready to prepare')->assertSuccessful();
    expect(Site::query()->count())->toBe(0)
        ->and(Locale::query()->count())->toBe(0)
        ->and(app(MediaSpaces::class)->listForOrganization($org->id))->toBe([]);
    $this->artisan('workspace:prepare-public-site', $arguments + ['--apply-setup' => true])
        ->expectsOutputToContain('Prepared website')->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    expect($site->hostname)->toBe('elcomware.com')
        ->and($site->defaultLocale->tag)->toBe('en')
        ->and(SiteLocale::query()->where('site_id', $site->id)->where('enabled', true)->with('locale')->get()->pluck('locale.tag')->sort()->values()->all())->toBe(['en', 'fr'])
        ->and(array_map(fn ($space) => $space->key, app(MediaSpaces::class)->listForOrganization($org->id)))->toContain('brand', 'website');
    $snapshots = [$site->fresh()->toArray(), Locale::query()->get()->toArray(), SiteLocale::query()->get()->toArray()];
    $this->artisan('workspace:prepare-public-site', $arguments + ['--apply-setup' => true])
        ->expectsOutputToContain('already prepared')->assertSuccessful();
    expect([$site->fresh()->toArray(), Locale::query()->get()->toArray(), SiteLocale::query()->get()->toArray()])->toBe($snapshots);
    $this->artisan('workspace:import-public-review-drafts', $arguments + ['site' => $site->id])->assertSuccessful();
    $this->artisan('workspace:review-launch-media', $arguments)->expectsOutputToContain('Verified: 8, staged: 0, unchanged: 0. Nothing published.')->assertSuccessful();
    expect(Page::query()->count())->toBe(0)
        ->and(app(PublishedWebsite::class)->entries($org->id))->toBe([]);
});

it('preserves an existing partial locale setup for the editor to review', function (): void {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $locale = app(CreateLocale::class)->handle($org, $member, [
        'tag' => 'en', 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ]);
    $before = $locale->fresh()->toArray();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])
        ->expectsOutputToContain('Existing website or locale setup needs review')->assertFailed();
    expect(Site::query()->count())->toBe(0)
        ->and(Locale::query()->sole()->toArray())->toBe($before);
});
