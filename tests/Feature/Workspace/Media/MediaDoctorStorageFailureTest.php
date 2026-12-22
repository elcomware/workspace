<?php

use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Filesystem\Filesystem as LocalCleanup;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\MediaDoctorService;
use Modules\Media\Services\MediaStorage;

it('keeps failed doctor storage repairs visible and retries real bytes', function (bool $throw) {
    $root = sys_get_temp_dir().'/workspace-media-doctor-'.bin2hex(random_bytes(8));
    [$private, $privateDriver] = doctorFailureDisk($root.'/private', MediaStorage::PRIVATE_DISK, $throw);
    [$public, $publicDriver] = doctorFailureDisk($root.'/public', MediaStorage::PUBLIC_DISK, $throw);
    mkdir($root.'/web');
    symlink($root.'/public', $root.'/web/storage');
    $oldPath = public_path();
    app()->usePublicPath($root.'/web');

    try {
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Doctor Failure Org', 'doctor-failure-org');
        $member = Membership::where('organization_id', $org->id)->where('user_id', $user->id)->firstOrFail();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
        $library = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
        $ingest = app(LibraryIngest::class);
        $doc = $ingest->file($org, $library, 'Samples', $member, 'Legacy sample', 'legacy.txt', 'Original private bytes')['item'];
        $oldAsset = MediaVersion::with('asset')->findOrFail($doc->current_version_id)->asset;
        $canonical = $oldAsset->object_key;
        // Keep the private legacy original out of the scoped orphan directory.
        $legacy = 'legacy/'.$org->id.'/legacy.txt';
        $private->move($canonical, $legacy);
        $oldAsset->forceFill(['object_key' => $legacy])->save();
        $badRaster = $ingest->file($org, $library, 'Samples', $member, 'Broken sample', 'broken.png', 'Invalid raster bytes')['item'];
        $goodRaster = $ingest->file($org, $library, 'Samples', $member, 'Photo sample', 'valid.png', UploadedFile::fake()->image('valid.png', 800, 500)->getContent())['item'];
        $rendition = MediaRendition::where('version_id', $goodRaster->current_version_id)->where('preset', 'thumb_640')->with('asset')->firstOrFail();
        $originalRenditionBytes = $private->get($rendition->asset->object_key);
        $missingReady = MediaRendition::where('version_id', $goodRaster->current_version_id)
            ->where('preset', 'thumb_160')->with('asset')->firstOrFail();
        $private->delete($missingReady->asset->object_key);
        $publicLink = 'media/'.$org->id.'/website/legacy-link.webp';
        $publicationId = doctorTestPublication($org->id, $member->id, $rendition->version_id, $rendition->id, $publicLink);
        $privateOrphan = $org->id.'/shared/private-orphan.txt';
        $publicOrphan = 'media/'.$org->id.'/shared/public-orphan.txt';
        $private->put($privateOrphan, 'private orphan bytes');
        $public->put($publicOrphan, 'public orphan bytes');
        $privateDriver->failDelete = $privateOrphan;
        $privateDriver->failMove = $legacy;
        $publicDriver->failDelete = $publicOrphan;
        $publicDriver->failWrite = $publicLink;
        $doctor = app(MediaDoctorService::class);

        // Reading can fail even when exists() succeeds; do not publish an empty file.
        $privateDriver->failRead = $rendition->asset->object_key;
        $failedRead = $doctor->diagnose($org->id, true);
        expect($failedRead['broken_public_links'])->toContain(['publication_id' => $publicationId, 'public_path' => $publicLink, 'reason' => 'public file is missing and no verified repair was applied'])
            ->and($publicDriver->failedWrites)->toBe(0)
            ->and($failedRead['fixed'])->toContain("Generated missing renditions for version #{$goodRaster->current_version_id}.")
            ->and(array_column($failedRead['missing_files'], 'asset_id'))->not->toContain($missingReady->asset_id);
        $private->assertExists($missingReady->asset->object_key);
        $privateDriver->failRead = null;

        // Same size, different SHA: the doctor must not publish unverified private bytes.
        $private->put($rendition->asset->object_key, str_repeat('x', strlen($originalRenditionBytes)));
        $corruptSource = $doctor->diagnose($org->id, true);
        expect($corruptSource['broken_public_links'])->toHaveCount(1)
            ->and($publicDriver->failedWrites)->toBe(0);
        $public->assertMissing($publicLink);
        $private->put($rendition->asset->object_key, $originalRenditionBytes);

        // The write leaves a partial file, and compensating deletion also fails.
        $publicDriver->failDelete = [$publicOrphan, $publicLink];
        $failed = $doctor->diagnose($org->id, true);
        expect($failed['broken_public_links'])->toContain(['publication_id' => $publicationId, 'public_path' => $publicLink, 'reason' => 'public file is missing and no verified repair was applied'])
            ->and($publicDriver->failedWrites)->toBe(1)
            ->and(array_column($failed['orphan_files'], 'path'))->toEqualCanonicalizing([$privateOrphan, $publicOrphan])
            ->and(array_column($failed['placement']['public_leaks'], 'path'))->toContain($publicOrphan)
            ->and(array_column($failed['placement']['noncanonical_originals'], 'asset_id'))->toContain($oldAsset->id)
            ->and(array_column($failed['missing_renditions'], 'version_id'))->toContain($badRaster->current_version_id)
            ->and($failed['fixed'])->not->toContain("Repaired public link {$publicLink}.")
            ->and($failed['fixed'])->not->toContain("Generated missing renditions for version #{$badRaster->current_version_id}.")
            ->and($oldAsset->refresh()->object_key)->toBe($legacy)
            ->and($private->get($legacy))->toBe('Original private bytes');
        expect($public->get($publicLink))->toBe('partial');
        $private->assertMissing($canonical);

        // A later audit must still flag the extant partial object. Even --fix
        // does not overwrite it; an explicit administrator cleanup is needed.
        $secondScan = $doctor->diagnose($org->id);
        $secondFix = $doctor->diagnose($org->id, true);
        $mismatch = ['publication_id' => $publicationId, 'public_path' => $publicLink, 'reason' => 'public file does not match the recorded rendition size or checksum'];
        expect($secondScan['broken_public_links'])->toContain($mismatch)
            ->and($secondFix['broken_public_links'])->toContain($mismatch)
            ->and($secondFix['fixed'])->not->toContain("Repaired public link {$publicLink}.")
            ->and($publicDriver->failedWrites)->toBe(1)
            ->and($public->get($publicLink))->toBe('partial');

        $privateDriver->failDelete = $privateDriver->failMove = $publicDriver->failDelete = $publicDriver->failWrite = null;
        $public->delete($publicLink);
        $fixed = $doctor->diagnose($org->id, true);
        expect($fixed['broken_public_links'])->toBeEmpty()
            ->and($fixed['orphan_files'])->toBeEmpty()
            ->and($fixed['placement']['noncanonical_originals'])->toBeEmpty()
            ->and($fixed['fixed'])->toContain("Repaired public link {$publicLink}.")
            ->and($public->get($publicLink))->toBe($originalRenditionBytes)
            ->and($oldAsset->refresh()->object_key)->toBe($canonical)
            ->and($private->get($canonical))->toBe('Original private bytes')
            ->and(array_column($fixed['missing_renditions'], 'version_id'))->toContain($badRaster->current_version_id);
        $private->assertMissing($privateOrphan);
        $public->assertMissing($publicOrphan);
    } finally {
        app()->usePublicPath($oldPath);
        unlink($root.'/web/storage');
        (new LocalCleanup)->deleteDirectory($root);
    }
})->with(['returns false' => false, 'throws' => true]);

function doctorFailureDisk(string $root, string $name, bool $throw): array
{
    $driver = new class($root) extends LocalFilesystemAdapter
    {
        public ?string $failWrite = null;

        public ?string $failRead = null;

        public array|string|null $failDelete = null;

        public ?string $failMove = null;

        public int $failedWrites = 0;

        public function write(string $path, string $contents, Config $config): void
        {
            if ($path === $this->failWrite) {
                $this->failedWrites++;
                parent::write($path, 'partial', $config);
                throw UnableToWriteFile::atLocation($path, 'Synthetic write failure');
            }

            parent::write($path, $contents, $config);
        }

        public function read(string $path): string
        {
            if ($path === $this->failRead) {
                throw UnableToReadFile::fromLocation($path, 'Synthetic read failure');
            }

            return parent::read($path);
        }

        public function delete(string $path): void
        {
            if (in_array($path, (array) $this->failDelete, true)) {
                throw UnableToDeleteFile::atLocation($path, 'Synthetic delete failure');
            }

            parent::delete($path);
        }

        public function move(string $source, string $destination, Config $config): void
        {
            if ($source === $this->failMove) {
                throw UnableToMoveFile::fromLocationTo($source, $destination);
            }

            parent::move($source, $destination, $config);
        }
    };
    $disk = new FilesystemAdapter(new Filesystem($driver), $driver, ['root' => $root, 'throw' => $throw]);
    Storage::set($name, $disk);

    return [$disk, $driver];
}

function doctorTestPublication(int $orgId, int $memberId, int $versionId, int $renditionId, string $path): int
{
    $org = ['organization_id' => $orgId];
    $version = $org + ['version_id' => $versionId];
    $locale = DB::table('locales')->insertGetId($org + [
        'tag' => 'en', 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'UTC',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'YYYY-MM-DD', 'percent_pattern' => '%',
    ]);
    $site = DB::table('sites')->insertGetId($org + [
        'hostname' => 'example.invalid', 'default_locale_id' => $locale,
        'name' => 'Synthetic site', 'contacts' => '[]', 'social_links' => '[]',
    ]);
    $attachment = DB::table('media_attachments')->insertGetId($version + [
        'mediable_type' => 'site', 'mediable_id' => $site, 'collection' => 'photos', 'position' => 1,
    ]);
    $right = DB::table('media_rights')->insertGetId($version + [
        'rights_holder' => 'Synthetic author', 'license' => 'Test', 'permitted_use' => 'Test', 'public_use' => true, 'starts' => now()->toDateString(),
    ]);
    $approval = DB::table('approval_requests')->insertGetId($org + [
        'subject' => 'Synthetic report', 'requested_by' => $memberId, 'requested_at' => now(), 'status' => 'approved',
    ]);

    return DB::table('media_publications')->insertGetId($version + [
        'attachment_id' => $attachment, 'rendition_id' => $renditionId, 'site_id' => $site, 'rights_id' => $right,
        'approval_id' => $approval, 'published_by' => $memberId, 'public_path' => $path, 'published_at' => now(),
    ]);
}
