<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\SyncSiteLocale;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('derives the existing builder creation prerequisites without granting the ability to create', function (): void {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $directory = app(OrganizationProvisioning::class);
    $org = $directory->bootstrap($owner, 'Synthetic Publishing Studio', 'synthetic-workbench');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $directory->addMember($org, $reader, 'Reader', 'member', $actor);
    $base = "/work/{$org->slug}/publishing";
    $view = $base.'?view=pages';
    actingAs($owner);
    get($view)->assertInertia(fn ($page) => $page->where('pageBuilder.creationState', 'no_site')->where('pageBuilder.pages', []));

    $fields = ['direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome', 'decimal_mark' => '.',
        'group_mark' => ',', 'precision_digits' => 0, 'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%'];
    $fr = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'fr-FR'] + $fields);
    $site = app(CreateSite::class)->handle($org, $actor, [
        'hostname' => 'synthetic-publishing.example.test', 'default_locale_id' => $fr->id, 'name' => 'French site',
    ]);
    get($view)->assertInertia(fn ($page) => $page->where('pageBuilder.creationState', 'needs_english'));

    $en = app(CreateLocale::class)->handle($org, $actor, ['tag' => 'en-GB'] + $fields);
    app(SyncSiteLocale::class)->handle($org, $actor, $site, $en->id, true);
    get($view)->assertInertia(fn ($page) => $page->where('pageBuilder.creationState', 'ready')->where('capabilities.manage', true));

    actingAs($reader);
    get($view)->assertInertia(fn ($page) => $page->where('pageBuilder.creationState', 'ready')->where('capabilities.manage', false));
    post($base.'/page-builder/pages', ['title' => 'Blocked', 'slug' => 'blocked'])->assertForbidden();
});
