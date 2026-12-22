<?php

use App\Contracts\Media\MediaSlot;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Filesystem\Filesystem as LocalCleanup;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\PublicCopies;
use Modules\Media\Services\SlotAssignments;

it('keeps private version state when the original write fails and can retry safely', function (bool $throw) {
    [$root, $disk, $adapter] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, $throw);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $ingest = app(LibraryIngest::class);
        $old = $ingest->file($org, $library, 'Downloads', $member, 'Guide', 'guide.txt', 'Previous guide');
        $item = $old['item'];
        $version = MediaVersion::with('asset')->findOrFail($item->current_version_id);
        $files = $disk->allFiles();

        $adapter->failSuffix = '/guide.txt';
        expect(fn () => $ingest->file($org, $library, 'Downloads', $member, 'Guide', 'guide.txt', 'Corrected guide'))
            ->toThrow(UnableToWriteFile::class);
        expect(fn () => $ingest->file($org, $library, 'Downloads', $member, 'New guide', 'guide.txt', 'Another guide'))
            ->toThrow(UnableToWriteFile::class);

        expect($item->refresh()->current_version_id)->toBe($version->id)
            ->and(MediaVersion::where('item_id', $item->id)->count())->toBe(1)
            ->and(Asset::where('organization_id', $org->id)->count())->toBe(1)
            ->and(MediaItem::where('library_id', $library->id)->count())->toBe(1)
            ->and($disk->allFiles())->toBe($files)
            ->and($disk->get($version->asset->object_key))->toBe('Previous guide');

        $adapter->failSuffix = null;
        $retry = $ingest->file($org, $library, 'Downloads', $member, 'Guide', 'guide.txt', 'Corrected guide');
        $new = MediaVersion::with('asset')->findOrFail($retry['item']->current_version_id);
        expect($retry['action'])->toBe('versioned')
            ->and($new->revision)->toBe(2)
            ->and($disk->get($new->asset->object_key))->toBe('Corrected guide')
            ->and($disk->get($version->asset->object_key))->toBe('Previous guide');
    } finally {
        (new LocalCleanup)->deleteDirectory($root);
    }
})->with(['returns false' => false, 'throws' => true]);

it('keeps every previously published copy if a replacement rendition fails and swaps on successful retry', function (bool $throw) {
    [$privateRoot, $private] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, true);
    [$publicRoot, $public, $adapter] = mediaPublicationTestDisk(MediaStorage::PUBLIC_DISK, $throw);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $ingest = app(LibraryIngest::class);
        $copies = app(PublicCopies::class);

        $png = UploadedFile::fake()->image('photo.png', 1280, 800);
        $original = $ingest->file($org, $library, 'Photos', $member, 'Team photo', 'photo.png', $png->getContent());
        $item = $original['item'];
        $priorVersion = $item->current_version_id;
        $priorPaths = $copies->publish($item);
        $priorFiles = $public->allFiles();
        $priorContent = array_map($public->get(...), $priorPaths);
        expect(array_keys($priorPaths))->toEqualCanonicalizing(['original', 'thumb_640', 'web_1024']);

        $replacement = UploadedFile::fake()->image('photo.png', 1300, 800);
        $next = $ingest->file($org, $library, 'Photos', $member, 'Team photo', 'photo.png', $replacement->getContent());
        $nextVersion = $next['item']->current_version_id;
        $current = MediaVersion::with('asset')->findOrFail($nextVersion);
        $private->assertExists($current->asset->object_key);

        $adapter->failSuffix = '/thumb_640.webp';
        expect(fn () => $copies->publish($item->refresh()))->toThrow(UnableToWriteFile::class);

        expect(MediaPublicCopy::where('version_id', $priorVersion)->count())->toBe(3)
            ->and(MediaPublicCopy::where('version_id', $nextVersion)->count())->toBe(0)
            ->and($copies->isPublished($item))->toBeFalse()
            ->and($public->allFiles())->toBe($priorFiles)
            ->and(array_map($public->get(...), $priorPaths))->toBe($priorContent);

        $adapter->failSuffix = null;
        $published = $copies->publish($item);
        expect(MediaPublicCopy::where('version_id', $priorVersion)->count())->toBe(0)
            ->and(MediaPublicCopy::where('version_id', $nextVersion)->count())->toBe(3)
            ->and($copies->isPublished($item))->toBeTrue();
        $public->assertMissing(array_values($priorPaths));
        $public->assertExists(array_values($published));
        expect($public->get($published['original']))->toBe($replacement->getContent());
    } finally {
        (new LocalCleanup)->deleteDirectory($privateRoot);
        (new LocalCleanup)->deleteDirectory($publicRoot);
    }
})->with(['returns false' => false, 'throws' => true]);

it('never overwrites an existing same-version public URL when its source bytes differ', function (bool $throw) {
    [$privateRoot, $private] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, true);
    [$publicRoot, $public, $adapter] = mediaPublicationTestDisk(MediaStorage::PUBLIC_DISK, $throw);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $copies = app(PublicCopies::class);
        $item = app(LibraryIngest::class)->file($org, $library, 'Downloads', $member, 'Guide', 'guide.txt', 'Original public bytes')['item'];
        $version = MediaVersion::with('asset')->findOrFail($item->current_version_id);
        $paths = $copies->publish($item);
        $prior = MediaPublicCopy::where('version_id', $version->id)->sole();
        $adapter->failSuffix = '/original.txt';

        // A healthy same-version retry is a no-op at the filesystem level.
        expect($copies->publish($item))->toBe($paths)
            ->and($adapter->failedWrites)->toBe(0);

        // Simulate an out-of-band storage repair/change keeping the same version.
        $private->put($version->asset->object_key, 'Unexpected source bytes');
        expect(fn () => $copies->publish($item))->toThrow(RuntimeException::class, 'A private media file does not match its recorded size or checksum.');
        expect($adapter->failedWrites)->toBe(0)
            ->and($public->get($paths['original']))->toBe('Original public bytes')
            ->and($prior->refresh()->sha256)->toBe(hash('sha256', 'Original public bytes'))
            ->and($prior->public_path)->toBe($paths['original'])
            ->and(MediaPublicCopy::where('version_id', $version->id)->count())->toBe(1);
    } finally {
        (new LocalCleanup)->deleteDirectory($privateRoot);
        (new LocalCleanup)->deleteDirectory($publicRoot);
    }
})->with(['returns false' => false, 'throws' => true]);

it('cannot republish a missing public rendition from private bytes with a different recorded hash', function () {
    [$privateRoot, $private] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, true);
    [$publicRoot, $public, $adapter] = mediaPublicationTestDisk(MediaStorage::PUBLIC_DISK, false);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $copies = app(PublicCopies::class);
        $item = app(LibraryIngest::class)->file($org, $library, 'Photos', $member, 'Photo', 'photo.png', UploadedFile::fake()->image('photo.png', 800, 500)->getContent())['item'];
        $paths = $copies->publish($item);
        $publicRow = MediaPublicCopy::where('item_id', $item->id)->where('preset', 'thumb_640')->sole();
        $source = MediaRendition::where('version_id', $item->current_version_id)->where('preset', 'thumb_640')->with('asset')->firstOrFail()->asset;
        $originalBytes = $private->get($source->object_key);
        $public->delete($paths['thumb_640']);
        $private->put($source->object_key, str_repeat('x', strlen($originalBytes)));
        $adapter->failSuffix = '/thumb_640.webp';

        expect(fn () => $copies->publish($item))->toThrow(RuntimeException::class, 'A private media file does not match its recorded size or checksum.');
        $public->assertMissing($paths['thumb_640']);
        $public->assertExists($paths['original']);
        expect($adapter->failedWrites)->toBe(0)
            ->and($publicRow->refresh()->sha256)->toBe($source->sha256);

        $private->put($source->object_key, $originalBytes);
        $adapter->failSuffix = null;
        expect($copies->publish($item))->toBe($paths)
            ->and($public->get($paths['thumb_640']))->toBe($originalBytes)
            ->and($publicRow->refresh()->sha256)->toBe(hash('sha256', $originalBytes));
    } finally {
        (new LocalCleanup)->deleteDirectory($privateRoot);
        (new LocalCleanup)->deleteDirectory($publicRoot);
    }
});

it('does not forget published metadata when a non-throwing disk rejects withdrawal', function () {
    [$privateRoot] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, true);
    [$publicRoot, $public, $adapter] = mediaPublicationTestDisk(MediaStorage::PUBLIC_DISK, false);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $copies = app(PublicCopies::class);
        $item = app(LibraryIngest::class)->file($org, $library, 'Downloads', $member, 'Guide', 'guide.txt', 'Existing copy')['item'];
        $path = $copies->publish($item)['original'];

        $adapter->failDelete = true;
        expect(fn () => $copies->withdraw($item))->toThrow(RuntimeException::class, 'Public media storage could not remove the published copy.');
        expect($public->get($path))->toBe('Existing copy')
            ->and($copies->isPublished($item))->toBeTrue()
            ->and(MediaPublicCopy::where('public_path', $path)->exists())->toBeTrue();
    } finally {
        (new LocalCleanup)->deleteDirectory($privateRoot);
        (new LocalCleanup)->deleteDirectory($publicRoot);
    }
});

it('invalidates a warmed slot even when deleting a later public copy fails', function (string $operation) {
    [$privateRoot] = mediaPublicationTestDisk(MediaStorage::PRIVATE_DISK, true);
    [$publicRoot, $public, $adapter] = mediaPublicationTestDisk(MediaStorage::PUBLIC_DISK, false);
    try {
        [$org, $library, $member] = mediaPublicationTestLibrary();
        $copies = app(PublicCopies::class);
        $items = app(LibraryIngest::class);
        $key = 'site.image.studio';
        $cacheKey = 'org:'.$org->id.':media-slots:v3';
        $item = $items->file($org, $library, 'Photos', $member, 'Team photo', 'photo.png', UploadedFile::fake()->image('photo.png', 1280, 800)->getContent())['item'];
        $priorPaths = $copies->publish($item);
        app(SlotAssignments::class)->put($item, $key, $member->id);
        expect(mediaPublicationCachedSlot($org->id, $key)?->url)->toEndWith($priorPaths['original']);
        expect(Cache::has($cacheKey))->toBeTrue();

        // Original is deleted successfully before this later derivative fails.
        $adapter->failDelete = true;
        $adapter->failDeletePath = $priorPaths['thumb_640'];
        if ($operation === 'replacement') {
            $item = $items->file($org, $library, 'Photos', $member, 'Team photo', 'photo.png', UploadedFile::fake()->image('photo.png', 1300, 800)->getContent())['item'];
        }
        expect(fn () => match ($operation) {
            'withdraw' => $copies->withdraw($item),
            'bulk withdraw' => $copies->withdrawByItemIds([$item->id]),
            'replacement' => $copies->publish($item),
        })->toThrow(RuntimeException::class, 'Public media storage could not remove the published copy.');

        $public->assertMissing($priorPaths['original']);
        $public->assertExists($priorPaths['thumb_640']);
        expect(Cache::has($cacheKey))->toBeFalse();
        $resolved = mediaPublicationCachedSlot($org->id, $key);
        if ($operation === 'replacement') {
            $current = MediaPublicCopy::where('item_id', $item->id)->where('version_id', $item->current_version_id)->where('preset', 'original')->sole();
            $public->assertExists($current->public_path);
            expect($resolved?->url)->toEndWith($current->public_path);
        } else {
            expect($resolved)->toBeNull();
        }
    } finally {
        (new LocalCleanup)->deleteDirectory($privateRoot);
        (new LocalCleanup)->deleteDirectory($publicRoot);
    }
})->with(['withdraw', 'bulk withdraw', 'replacement']);

// SlotDirectory bypasses its cache in transactions. Share the isolated test
// PDO via a read-only connection view so actual slot resolution can warm and
// read the cache without committing or escaping the test database transaction.
function mediaPublicationCachedSlot(int $organizationId, string $key): ?MediaSlot
{
    $previous = DB::getDefaultConnection();
    $readerName = 'media_publication_cache_reader';
    config(['database.connections.'.$readerName => DB::connection($previous)->getConfig()]);
    $reader = DB::connection($readerName);
    $reader->setPdo(DB::connection($previous)->getPdo());
    $reader->setReadPdo(DB::connection($previous)->getPdo());
    DB::setDefaultConnection($readerName);

    try {
        return app(MediaSlots::class)->resolve($organizationId, $key);
    } finally {
        DB::setDefaultConnection($previous);
        DB::purge($readerName);
    }
}

function mediaPublicationTestDisk(string $name, bool $throw): array
{
    $root = sys_get_temp_dir().'/workspace-media-write-'.bin2hex(random_bytes(8));
    $adapter = new class($root) extends LocalFilesystemAdapter
    {
        public ?string $failSuffix = null;

        public int $failedWrites = 0;

        public bool $failDelete = false;

        public ?string $failDeletePath = null;

        public function delete(string $path): void
        {
            if ($this->failDelete && ($this->failDeletePath === null || $this->failDeletePath === $path)) {
                throw UnableToDeleteFile::atLocation($path, 'Synthetic delete failure');
            }

            parent::delete($path);
        }

        public function write(string $path, string $contents, Config $config): void
        {
            if ($this->failSuffix !== null && str_ends_with($path, $this->failSuffix)) {
                $this->failedWrites++;
                parent::write($path, 'partial write', $config);
                throw UnableToWriteFile::atLocation($path, 'Synthetic partial write');
            }

            parent::write($path, $contents, $config);
        }
    };
    $disk = new FilesystemAdapter(new Filesystem($adapter), $adapter, ['root' => $root, 'throw' => $throw]);
    Storage::set($name, $disk);

    return [$root, $disk, $adapter];
}

function mediaPublicationTestLibrary(): array
{
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Media Write Org', 'media-write-org');
    $member = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $library = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();

    return [$org, $library, $member];
}
