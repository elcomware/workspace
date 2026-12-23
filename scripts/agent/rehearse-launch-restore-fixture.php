<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Services\LedgerReports;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\PublicCopies;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;

// Test-only fixture; excluded from release archives. Never run on a deployed database.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = config('database.connections.pgsql.database');
if (! $app->environment('testing') || config('database.default') !== 'pgsql' || config('database.connections.pgsql.host') !== '127.0.0.1' ||
 ! is_string($db) || ! preg_match('/^workspace_restore_qa_[a-f0-9]{8}_(source|target)$/D', $db) ||
 DB::scalar('select current_database()') !== $db || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    throw new RuntimeException('Isolated synthetic restoration only.');
}
$storagePath = storage_path();
if (! preg_match('~^/tmp/workspace-restore-qa-[a-zA-Z0-9]+/(source|target)-storage$~D', $storagePath)
    || config('filesystems.disks.local.root') !== $storagePath.'/app/private'
    || config('filesystems.disks.public.root') !== $storagePath.'/app/public') {
    throw new RuntimeException('Expected isolated synthetic storage.');
}
if (($argv[1] ?? null) === 'init') {
    if (! str_ends_with($db, '_source') || User::query()->exists()) {
        throw new RuntimeException('Expected fresh source only.');
    }
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    if (Artisan::call('workspace:prepare-public-site', ['membership' => $actor->id, '--apply-setup' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    $site = Site::query()->where('organization_id', $org->id)->sole();
    if (Artisan::call('workspace:import-public-review-drafts', ['membership' => $actor->id, 'site' => $site->id, '--apply-drafts' => true, '--manifest-sha' => '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c']) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    foreach (PageVersion::query()->where('organization_id', $org->id)->orderBy('id')->get() as $v) {
        app(PublishPageVersion::class)->handle($org, $actor, $v);
    }
    $lib = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'website')->sole();
    $ingest = app(LibraryIngest::class);
    $private = $ingest->file($org, $lib, 'Recovery sample', $actor, 'Private synthetic note', 'note.txt', 'Private QA restore sample only.');
    $image = imagecreatetruecolor(320, 240);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 120));
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);
    $pic = $ingest->file($org, $lib, 'Recovery sample', $actor, 'Public synthetic image', 'sample.png', $png);
    $copies = app(PublicCopies::class)->publish($pic['item']);
    if (count($copies) < 1) {
        throw new RuntimeException('No public copies produced.');
    }
    echo "Created synthetic records and real private/public files only\n";
    exit;
}
if (($argv[1] ?? null) !== 'snapshot') {
    throw new RuntimeException('Usage: init or snapshot.');
}
$actor = Membership::query()->sole();
$org = $actor->organization;
$owner = $actor->user;
$items = MediaItem::query()->where('organization_id', $org->id)->with('currentVersion.asset')->orderBy('id')->get();
$private = [];
foreach ($items as $item) {
    $asset = $item->currentVersion->asset;
    $bytes = Storage::disk($asset->disk)->get($asset->object_key);
    if (! is_string($bytes)) {
        throw new RuntimeException('Private original missing.');
    }
    $hash = hash('sha256', $bytes);
    if ($hash !== $asset->sha256) {
        throw new RuntimeException('Private original hash mismatch.');
    }
    $private[$item->title] = $hash;
}
$public = [];
foreach (Storage::disk('public')->allFiles() as $file) {
    $bytes = Storage::disk('public')->get($file);
    $public[$file] = hash('sha256', $bytes);
}
ksort($public);
if (count($private) !== 2 || count($public) < 1 || ! app(AccessControl::class)->hasPermission($owner, $org, 'publishing.manage')) {
    throw new RuntimeException('Fixture measurements incomplete.');
}
$entityId = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->sole()->id;
$trial = app(LedgerReports::class)->trialBalance($org->id, $entityId, '2026-12-31', '2026-01-01', true, 'XOF');
if (! $trial['balanced'] || $trial['rows'] !== []) {
    throw new RuntimeException('Expected empty synthetic trial balance.');
}
$result = ['trial_balance' => $trial, 'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all(), 'user_count' => User::query()->count(), 'memberships' => Membership::query()->count(), 'site_count' => Site::query()->count(), 'published' => array_map(fn ($e) => [$e->id, $e->kind, $e->published['en']['title'], $e->published['fr']['title']], app(PublishedWebsite::class)->entries($org->id)), 'private_originals' => $private, 'public_copies' => $public, 'public_copy_rows' => MediaPublicCopy::query()->count(), 'private_publication_count' => MediaPublicCopy::query()->where('version_id', $items->first()->current_version_id)->count(), 'owner_can_edit' => true];
if (count($result['published']) !== 4 || $result['private_publication_count'] !== 0 || $result['public_copy_rows'] !== count($public)) {
    throw new RuntimeException('Expected synthetic catalogue and media state.');
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
