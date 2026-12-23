<?php

use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Services\MediaStorage;

it('verifies and stages the exact launch media privately without duplicates or publication', function (): void {
    Queue::fake();
    Storage::fake(MediaStorage::PRIVATE_DISK);
    Storage::fake(MediaStorage::PUBLIC_DISK);
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $actor->id);
    $args = ['membership' => $actor->id];
    $sha = 'e9bf72fe57a16071ac924c3325cae6acc2755e53d43613f0d630127ce1541813';
    $this->artisan('workspace:review-launch-media', $args)
        ->expectsOutputToContain('Verified: 8, staged: 0, unchanged: 0. Nothing published.')
        ->assertSuccessful();
    expect(MediaItem::query()->where('organization_id', $org->id)->count())->toBe(0);
    $this->artisan('workspace:review-launch-media', $args + ['--apply-private' => true])
        ->expectsOutputToContain('The exact review manifest fingerprint is required.')
        ->assertFailed();
    $this->artisan('workspace:review-launch-media', $args + ['--apply-private' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('Verified: 0, staged: 8, unchanged: 0. Nothing published.')
        ->assertSuccessful();
    $items = MediaItem::query()->where('organization_id', $org->id)->with('currentVersion.asset')->orderBy('id')->get();
    expect($items)->toHaveCount(8);
    $manifest = json_decode(file_get_contents(base_path('deploy/production/content-review/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $hashes = collect($manifest['media'])->pluck('sha256', 'role');
    foreach ($items as $item) {
        $version = $item->currentVersion;
        $asset = $version->asset;
        expect($version->metadata['source'])->toBe('launch-review')
            ->and($asset->disk)->toBe(MediaStorage::PRIVATE_DISK)
            ->and(hash('sha256', Storage::disk(MediaStorage::PRIVATE_DISK)->get($asset->object_key)))->toBe($hashes[$version->metadata['role']]);
    }
    expect(MediaPublicCopy::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(Storage::disk(MediaStorage::PUBLIC_DISK)->allFiles())->toBe([]);
    $this->artisan('workspace:review-launch-media', $args + ['--apply-private' => true, '--manifest-sha' => $sha])
        ->expectsOutputToContain('Verified: 0, staged: 0, unchanged: 8. Nothing published.')
        ->assertSuccessful();
    expect(MediaItem::query()->where('organization_id', $org->id)->orderBy('id')->pluck('id')->all())->toBe($items->pluck('id')->all());
    Queue::assertPushed(GenerateMediaRenditions::class, 6);
});
