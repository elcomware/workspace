<?php

// Isolated archive rehearsal only: run from an extracted local release with a
// fresh disposable PostgreSQL database. This script is not part of the release.
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\MediaItem;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\SyncSiteLocale;
use Modules\Publishing\Models\Page;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.host') !== '127.0.0.1'
    || config('mail.default') !== 'array'
    || config('queue.default') !== 'sync'
    || config('integrations-google-calendar.enabled') !== false
    || config('integrations-hubspot.company_preview_enabled') !== false
    || config('integrations-github-ci.enabled') !== false) {
    throw new RuntimeException('Expected an isolated local test database and disabled outbound services.');
}
$database = config('database.connections.pgsql.database');
if (! is_string($database) || preg_match('/^workspace_launch_qa_[a-f0-9]{8}$/D', $database) !== 1
    || DB::scalar('select current_database()') !== $database
    || User::query()->exists() || Organization::query()->exists()) {
    throw new RuntimeException('Expected a fresh isolated release rehearsal database.');
}

// The synthetic verified identity is a test fixture, never a first-owner
// production operation. Real owners must complete the normal verification flow.
$owner = User::query()->create([
    'name' => 'Synthetic launch reviewer',
    'email' => 'synthetic-launch-review@example.invalid',
    'password' => Hash::make(Str::random(48)),
]);
$owner->forceFill(['email_verified_at' => now()])->save();
$organization = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
$actor = Membership::query()->where('organization_id', $organization->id)->firstOrFail();
$defaults = [
    'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
    'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
    'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
];
$en = app(CreateLocale::class)->handle($organization, $actor, ['tag' => 'en'] + $defaults);
$fr = app(CreateLocale::class)->handle($organization, $actor, ['tag' => 'fr'] + $defaults);
$site = app(CreateSite::class)->handle($organization, $actor, ['hostname' => 'elcomware.com', 'default_locale_id' => $en->id, 'name' => 'Elcomware']);
app(SyncSiteLocale::class)->handle($organization, $actor, $site, $fr->id, true);
app(MediaSpaces::class)->syncOrganizationSpaces($organization->id, $actor->id);

if (is_dir(base_path('docs'))) {
    throw new RuntimeException('Expected extracted release without the reference docs tree.');
}
if (Artisan::call('workspace:import-public-review-drafts', ['membership' => $actor->id, 'site' => $site->id]) !== 0
    || ! str_contains(Artisan::output(), 'Ready to create four bilingual editorial drafts. No writes made.')) {
    throw new RuntimeException('Editorial review dry run did not pass.');
}
if (Artisan::call('workspace:review-launch-media', ['membership' => $actor->id]) !== 0
    || ! str_contains(Artisan::output(), 'Verified: 8, staged: 0, unchanged: 0. Nothing published.')) {
    throw new RuntimeException('Media review dry run did not pass.');
}
if (Page::query()->where('organization_id', $organization->id)->exists()
    || MediaItem::query()->where('organization_id', $organization->id)->exists()
    || app(PublishedWebsite::class)->entries($organization->id) !== []
    || User::query()->count() !== 1
    || Organization::query()->count() !== 1) {
    throw new RuntimeException('Launch dry run unexpectedly wrote or published records.');
}
echo json_encode([
    'fixture' => 'fresh isolated PostgreSQL; no demo seeder',
    'synthetic_owner_count' => 1,
    'site_locale_count' => 2,
    'editorial_drafts_ready' => 4,
    'review_media_verified' => 8,
    'pages_written' => 0,
    'media_written' => 0,
    'published_entries' => 0,
], JSON_THROW_ON_ERROR)."\n";
