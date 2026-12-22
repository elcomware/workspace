<?php

use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Filesystem\Filesystem as LocalCleanup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Actions\MoveMediaItems;
use Modules\Media\Actions\TrashFolder;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\PublicCopies;

it('reconciles exact public files on trash/move rollback but never republishes a committed removal', function (string $operation, bool $outerRollback) {
    $root = sys_get_temp_dir().'/workspace-media-rollback-'.bin2hex(random_bytes(8));
    Storage::set(MediaStorage::PRIVATE_DISK, Storage::build(['driver' => 'local', 'root' => $root.'/private', 'throw' => false]));
    $public = Storage::build(['driver' => 'local', 'root' => $root.'/public', 'throw' => false]);
    Storage::set(MediaStorage::PUBLIC_DISK, $public);

    try {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Rollback Org', 'rollback-org');
        $member = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
        $website = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
        $target = MediaLibrary::where('organization_id', $org->id)->where('code', 'shared')->firstOrFail()->folders()->firstOrFail();
        $item = app(LibraryIngest::class)->file($org, $website, 'Photo sample', $member, 'Original photo', 'photo.png', UploadedFile::fake()->image('photo.png', 1280, 800)->getContent())['item'];
        $folder = MediaFolder::findOrFail($item->folder_id);
        $versionId = $item->current_version_id;
        $paths = app(PublicCopies::class)->publish($item);
        $bytes = array_map($public->get(...), $paths);
        expect($paths)->toHaveCount(3);
        $run = fn () => $operation === 'trash'
            ? app(TrashFolder::class)->handle($owner, $website, $folder)
            : app(MoveMediaItems::class)->handle($owner, [$item->id], $target);

        $fail = ! $outerRollback;
        MediaEvent::creating(function (MediaEvent $event) use ($operation, &$fail, $public, $paths): void {
            if ($fail && $event->action === $operation) {
                $public->assertMissing(array_values($paths));
                throw new RuntimeException('Synthetic failure after physical removal.');
            }
        });
        if ($outerRollback) {
            expect(fn () => DB::transaction(function () use ($run, $paths, $public): void {
                expect($run())->toBe(1);
                $public->assertMissing(array_values($paths));
                throw new RuntimeException('Synthetic failure after physical removal.');
            }))->toThrow(RuntimeException::class, 'Synthetic failure after physical removal.');
        } else {
            expect($run)->toThrow(RuntimeException::class, 'Synthetic failure after physical removal.');
        }
        $item->refresh();
        expect($item->library_id)->toBe($website->id)
            ->and($item->folder_id)->toBe($folder->id)
            ->and($item->trashed_at)->toBeNull()
            ->and(MediaPublicCopy::where('version_id', $versionId)->count())->toBe(3)
            ->and(array_map($public->get(...), $paths))->toBe($bytes);

        $fail = false;
        expect($run())->toBe(1);
        $public->assertMissing(array_values($paths));
        expect(MediaPublicCopy::where('version_id', $versionId)->count())->toBe(0);
        if ($operation === 'trash') {
            expect($item->refresh()->trashed_at)->not->toBeNull();
        } else {
            expect($item->refresh()->library_id)->toBe($target->library_id);
        }
    } finally {
        (new LocalCleanup)->deleteDirectory($root);
    }
})->with([
    'trash action rollback' => ['trash', false],
    'move action rollback' => ['move', false],
    'trash enclosing rollback' => ['trash', true],
    'move enclosing rollback' => ['move', true],
]);

it('stops a protected move before privacy changes if existing public bytes cannot be recovered', function (bool $bothDisks) {
    $root = sys_get_temp_dir().'/workspace-media-rollback-'.bin2hex(random_bytes(8));
    $private = Storage::build(['driver' => 'local', 'root' => $root.'/private', 'throw' => false]);
    $public = Storage::build(['driver' => 'local', 'root' => $root.'/public', 'throw' => false]);
    Storage::set(MediaStorage::PRIVATE_DISK, $private);
    Storage::set(MediaStorage::PUBLIC_DISK, $public);

    try {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Rollback Source Org', 'rollback-source-org');
        $member = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
        $website = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
        $target = MediaLibrary::where('organization_id', $org->id)->where('code', 'shared')->firstOrFail()->folders()->firstOrFail();
        $item = app(LibraryIngest::class)->file($org, $website, 'Samples', $member, 'Guide', 'guide.txt', 'Published text')['item'];
        $paths = app(PublicCopies::class)->publish($item);
        $asset = MediaVersion::with('asset')->findOrFail($item->current_version_id)->asset;
        $wrongBytes = str_repeat('x', strlen('Published text'));
        $private->put($asset->object_key, $wrongBytes);
        if ($bothDisks) {
            $public->put($paths['original'], $wrongBytes);
        }

        expect(fn () => app(MoveMediaItems::class)->handle($owner, [$item->id], $target))
            ->toThrow(RuntimeException::class, 'Cannot remove a published copy that differs from its private source.');
        expect($item->refresh()->library_id)->toBe($website->id)
            ->and($public->get($paths['original']))->toBe($bothDisks ? $wrongBytes : 'Published text')
            ->and(MediaPublicCopy::where('item_id', $item->id)->sole()->sha256)->toBe(hash('sha256', 'Published text'));
    } finally {
        (new LocalCleanup)->deleteDirectory($root);
    }
})->with(['private only corrupt' => false, 'both disks equally corrupt' => true]);
