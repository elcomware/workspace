<?php

use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Services\MediaStorage;

it('retries a failed rendition write without advertising a missing file or recreating completed presets', function (bool $throw) {
    $fileSystem = new Illuminate\Filesystem\Filesystem;
    $root = sys_get_temp_dir().'/workspace-rendition-write-'.bin2hex(random_bytes(8));
    $driver = new class($root) extends LocalFilesystemAdapter
    {
        public bool $failRendition = false;

        public function write(string $path, string $contents, Config $config): void
        {
            if ($this->failRendition && str_ends_with($path, 'thumb_320.webp')) {
                throw UnableToWriteFile::atLocation($path, 'Synthetic write failure');
            }

            parent::write($path, $contents, $config);
        }
    };
    $disk = new FilesystemAdapter(new Filesystem($driver), $driver, ['root' => $root, 'throw' => $throw]);
    Storage::set(MediaStorage::PRIVATE_DISK, $disk);
    Bus::fake([GenerateMediaRenditions::class]);

    try {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Rendition Org', 'rendition-org');
        $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
        $library = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'shared')->firstOrFail();

        $this->actingAs($owner)->post("/media/{$library->id}/items", [
            'folder_id' => $library->folders()->firstOrFail()->id,
            'title' => 'Synthetic brand photo',
            'file' => UploadedFile::fake()->image('original.png', 1280, 800),
        ])->assertRedirect();

        $item = MediaItem::query()->where('title', 'Synthetic brand photo')->firstOrFail();
        $version = $item->current_version_id;
        Bus::assertDispatched(GenerateMediaRenditions::class, fn (GenerateMediaRenditions $job): bool => $job->versionId === $version);

        $item->forceFill(['status' => 'processing'])->save();
        $job = new GenerateMediaRenditions($version);
        $storage = app(MediaStorage::class);
        $assetsBefore = Asset::query()->where('organization_id', $org->id)->count();

        $driver->failRendition = true;
        expect(fn () => $job->handle($storage))->toThrow(UnableToWriteFile::class);

        $completed = MediaRendition::query()->where('version_id', $version)->with('asset')->sole();
        expect($completed->preset)->toBe('thumb_160')
            ->and($completed->job_status)->toBe('ready')
            ->and($item->refresh()->status)->toBe('processing');
        $disk->assertExists($completed->asset->object_key);
        $disk->assertMissing(str_replace('thumb_160.webp', 'thumb_320.webp', $completed->asset->object_key));
        expect(Asset::query()->where('organization_id', $org->id)->count())->toBe($assetsBefore + 1);

        $driver->failRendition = false;
        $job->handle($storage);
        $ready = MediaRendition::query()->where('version_id', $version)->with('asset')->get()->keyBy('preset');
        expect($ready->keys()->sort()->values()->all())->toBe(array_keys(GenerateMediaRenditions::PRESETS))
            ->and($ready['thumb_160']->id)->toBe($completed->id)
            ->and($ready['thumb_160']->asset_id)->toBe($completed->asset_id)
            ->and($item->refresh()->status)->toBe('ready');
        foreach ($ready as $preset => $rendition) {
            expect($rendition->job_status)->toBe('ready')
                ->and($rendition->width_px)->toBe(GenerateMediaRenditions::PRESETS[$preset]);
            $bytes = $disk->get($rendition->asset->object_key);
            expect(getimagesizefromstring($bytes)['mime'])->toBe('image/webp')
                ->and(hash('sha256', $bytes))->toBe($rendition->asset->sha256);
        }
        expect(Asset::query()->where('organization_id', $org->id)->count())->toBe($assetsBefore + 4);
    } finally {
        $fileSystem->deleteDirectory($root);
    }
})->with(['returns false' => false, 'throws' => true]);
