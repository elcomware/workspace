<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\MemberProfile;
use Modules\Media\Actions\AttachMediaToRecord;
use Modules\Media\Actions\CreateMediaItem;
use Modules\Media\Actions\EvaluateMediaAccess;
use Modules\Media\Actions\PlaceMediaHold;
use Modules\Media\Actions\PurgeMediaItem;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaGrant;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Queries\QueryMediaUsage;

it('creates versioned media items, enforces morph allowlist, evaluates ACL inheritance, tracks usage, and enforces hold/usage purge blockers', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Media Org', 'media-org');
    $ownerMembership = $org->memberships()->sole();

    $memberUser = User::factory()->create();
    $memberId = DB::table('memberships')->insertGetId([
        'organization_id' => $org->id,
        'user_id' => $memberUser->id,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $member = $org->memberships()->whereKey($memberId)->firstOrFail();

    $library = new MediaLibrary;
    $library->forceFill([
        'organization_id' => $org->id,
        'code' => 'brand',
        'title' => 'Brand Library',
        'classification' => 'publishable',
        'owner_id' => $ownerMembership->id,
    ])->save();

    $rootFolder = new MediaFolder;
    $rootFolder->forceFill([
        'organization_id' => $org->id,
        'library_id' => $library->id,
        'parent_id' => null,
        'name' => 'Root',
        'position' => 0,
        'inherit_access' => true,
        'created_by' => $ownerMembership->id,
    ])->save();

    $restrictedFolder = new MediaFolder;
    $restrictedFolder->forceFill([
        'organization_id' => $org->id,
        'library_id' => $library->id,
        'parent_id' => $rootFolder->id,
        'name' => 'Restricted',
        'position' => 1,
        'inherit_access' => false,
        'created_by' => $ownerMembership->id,
    ])->save();

    $cleanAsset = Asset::create([
        'organization_id' => $org->id,
        'disk' => 'private',
        'object_key' => 'org/'.$org->id.'/'.Str::uuid(),
        'original_name' => 'hero.webp',
        'media_type' => 'image/webp',
        'bytes' => 2048,
        'sha256' => hash('sha256', 'clean-asset-content'),
        'scan_status' => 'clean',
        'uploaded_by' => $ownerMembership->id,
    ]);

    $pendingAsset = Asset::create([
        'organization_id' => $org->id,
        'disk' => 'private',
        'object_key' => 'org/'.$org->id.'/'.Str::uuid(),
        'original_name' => 'draft.pdf',
        'media_type' => 'application/pdf',
        'bytes' => 4096,
        'sha256' => hash('sha256', 'pending-asset-content'),
        'scan_status' => 'quarantined',
        'uploaded_by' => $ownerMembership->id,
    ]);

    $creator = app(CreateMediaItem::class);
    $item = $creator->handle($org, $rootFolder, $ownerMembership, $cleanAsset, 'Hero Banner', 'image');
    expect($item->status)->toBe('ready')->and($item->current_version_id)->not->toBeNull();

    $processingItem = $creator->handle($org, $restrictedFolder, $ownerMembership, $pendingAsset, 'Draft Brief', 'document');
    expect($processingItem->status)->toBe('processing')->and($processingItem->current_version_id)->not->toBeNull();

    // ACL: library allow propagates to inheriting folder, blocked by inherit_access=false, overridden by explicit deny.
    MediaGrant::create([
        'organization_id' => $org->id,
        'library_id' => $library->id,
        'member_id' => $member->id,
        'action' => 'preview',
        'effect' => 'allow',
        'granted_by' => $ownerMembership->id,
        'starts_at' => now()->subMinute(),
    ]);

    $acl = app(EvaluateMediaAccess::class);
    expect($acl->allows($member, $item, 'preview'))->toBeTrue();
    expect($acl->allows($member, $processingItem, 'preview'))->toBeFalse();
    expect($acl->allows($member, $item, 'purge'))->toBeFalse();

    MediaGrant::create([
        'organization_id' => $org->id,
        'library_id' => $library->id,
        'item_id' => $item->id,
        'member_id' => $member->id,
        'action' => 'preview',
        'effect' => 'deny',
        'granted_by' => $ownerMembership->id,
        'starts_at' => now()->subMinute(),
    ]);
    expect($acl->allows($member, $item, 'preview'))->toBeFalse();

    // Morph allowlist enforcement.
    $version = MediaVersion::query()->findOrFail($item->current_version_id);
    $attach = app(AttachMediaToRecord::class);
    expect(fn () => $attach->handle($version, User::class, $owner->id, 'avatar'))
        ->toThrow(InvalidArgumentException::class);

    $attachment = $attach->handle($version, 'proposal', 42, 'cover', 0, $ownerMembership);

    // Direct business pointer + polymorphic attachment both appear in media_usage view.
    $profile = MemberProfile::query()->where('organization_id', $org->id)->where('member_id', $ownerMembership->id)->firstOrFail();
    $profile->update(['photo_id' => $cleanAsset->id]);

    $usage = app(QueryMediaUsage::class)->forItem($org, $item->id);
    $sourceTypes = array_column($usage, 'source_type');
    expect($sourceTypes)->toContain('member_profiles')->toContain('proposal');

    // Usage blocks purge.
    $purge = app(PurgeMediaItem::class);
    expect(fn () => $purge->handle($org, $item, $ownerMembership))
        ->toThrow(InvalidArgumentException::class);

    // Clear usage references, add legal hold -> hold still blocks purge.
    $attachment->delete();
    $profile->update(['photo_id' => null]);

    $hold = app(PlaceMediaHold::class)->handle($org, $item, $ownerMembership, 'Litigation preservation');
    expect(fn () => $purge->handle($org, $item, $ownerMembership))
        ->toThrow(InvalidArgumentException::class);

    // Release hold -> purge succeeds cleanly.
    $hold->update(['released_by' => $ownerMembership->id, 'released_at' => now()]);
    $purge->handle($org, $item, $ownerMembership);
    $this->assertDatabaseMissing('media_items', ['id' => $item->id]);
});
