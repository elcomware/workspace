<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaSlotAssignment;

it('previews and privately stages exact slot candidates, reusing only the earlier reviewed poster', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Queue::fake();
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $this->artisan('workspace:review-launch-media', [
        'membership' => $member->id, '--apply-private' => true,
        '--manifest-sha' => '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c',
    ])->assertSuccessful();
    expect(MediaItem::query()->count())->toBe(8);
    $this->artisan('workspace:review-launch-slots', ['membership' => $member->id])
        ->expectsOutputToContain('Verified: 48, staged: 0, unchanged: 0, reused: 1')->assertSuccessful();
    expect(MediaItem::query()->count())->toBe(8);
    $this->artisan('workspace:review-launch-slots', ['membership' => $member->id, '--apply-private' => true])
        ->expectsOutputToContain('The exact slot inventory SHA256 is required.')->assertFailed();
    $hash = hash_file('sha256', base_path('deploy/production/content-review/slot-inventory.json'));
    $options = ['membership' => $member->id, '--apply-private' => true, '--manifest-sha' => $hash];
    $this->artisan('workspace:review-launch-slots', $options)
        ->expectsOutputToContain('Verified: 0, staged: 48, unchanged: 0, reused: 1')->assertSuccessful();
    $ids = MediaItem::query()->orderBy('id')->pluck('id')->all();
    expect($ids)->toHaveCount(56)
        ->and(MediaPublicCopy::query()->count())->toBe(0)
        ->and(MediaSlotAssignment::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    $this->artisan('workspace:review-launch-slots', $options)
        ->expectsOutputToContain('Verified: 0, staged: 0, unchanged: 48, reused: 1')->assertSuccessful();
    expect(MediaItem::query()->orderBy('id')->pluck('id')->all())->toBe($ids);
    foreach (MediaItem::query()->with('currentVersion.asset')->get() as $item) {
        $asset = $item->currentVersion->asset;
        expect(hash('sha256', Storage::disk('local')->get($asset->object_key)))->toBe($asset->sha256);
    }
    $candidate = MediaItem::query()->where('title', 'Launch slot review - brand.mark')->sole();
    $asset = $candidate->currentVersion->asset;
    Storage::disk('local')->put($asset->object_key, 'synthetic damaged copy');
    $this->artisan('workspace:review-launch-slots', $options)
        ->expectsOutputToContain('An existing slot candidate needs editorial review; it was not changed.')->assertFailed();
    expect(MediaItem::query()->orderBy('id')->pluck('id')->all())->toBe($ids)
        ->and(Storage::disk('local')->get($asset->object_key))->toBe('synthetic damaged copy')
        ->and(MediaPublicCopy::query()->count())->toBe(0);
});
