<?php

use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Actions\ApproveDigitalRelease;
use Modules\Media\Actions\MoveMediaItems;
use Modules\Media\Actions\WithdrawDigitalRelease;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Queries\QueryMediaUsage;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\ProjectPrivacy;

it('pins an authorized private release to the exact version and retains its history', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    expect(app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true)->id)->toBe($release->id);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'media.digital_release_approved')->where('record_id', $release->id)->count())->toBe(1);
    $read = app(EligibleDigitalReleases::class);
    $dto = $read->find($org->id, $release->id);
    expect($dto)->not->toBeNull()
        ->and($dto->versionId)->toBe($version->id)
        ->and($dto->assetId)->toBe($version->asset_id)
        ->and($dto->sha256)->toBe(hash('sha256', 'Original download'))
        ->and($dto->label)->toBe('Edition 1')
        ->and($read->verifyStoredBytes($org->id, $release->id)?->versionId)->toBe($version->id);
    $evidenceItem = MediaVersion::where('asset_id', $right->evidence_id)->sole()->item_id;
    expect(app(QueryMediaUsage::class)->hasActiveBlockers($org, $evidenceItem))->toBeTrue();
    $new = app(LibraryIngest::class)->file($org, $library, 'Packages', $membership, 'Guide', 'guide.txt', 'Corrected version')['item'];
    expect($new->current_version_id)->not->toBe($version->id)
        ->and($read->find($org->id, $release->id)?->versionId)->toBe($version->id)
        ->and(app(QueryMediaUsage::class)->hasActiveBlockers($org, $item->id))->toBeTrue();
    expect(DB::table('media_usage')->where('organization_id', $org->id)->where('source_type', 'digital_release')->where('source_id', $release->id)->where('slot', 'release')->value('version_id'))->toEqual($version->id);
    app(WithdrawDigitalRelease::class)->handle($org, $membership, $release->id);
    app(WithdrawDigitalRelease::class)->handle($org, $membership, $release->id);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'media.digital_release_withdrawn')->where('record_id', $release->id)->count())->toBe(1);
    expect($read->find($org->id, $release->id))->toBeNull()
        ->and(app(QueryMediaUsage::class)->hasActiveBlockers($org, $item->id))->toBeTrue();
    expect(fn () => $release->refresh()->forceFill(['label' => 'Rewritten edition'])->save())->toThrow(LogicException::class);
    Storage::disk('public')->assertMissing('Packages/guide.txt');
});

it('fails closed for missing commercial attestation, wrong tenant, ordinary actor, and no actual scan', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $approve = app(ApproveDigitalRelease::class);
    expect(fn () => $approve->handle($org, $membership, $version->id, $right->id, 'Edition 1', false))->toThrow(ValidationException::class);
    expect(fn () => $approve->handle($org, $membership, $version->id, $right->id, 'Edition 1', 'false'))->toThrow(ValidationException::class);
    $other = User::factory()->create();
    $outside = app(BootstrapOrganization::class)->handle($other, 'Other Seller', 'other-seller');
    $outsider = Membership::where('organization_id', $outside->id)->where('user_id', $other->id)->sole();
    expect(fn () => $approve->handle($org, $outsider, $version->id, $right->id, 'Edition 1', true))->toThrow(AuthorizationException::class);
    $ordinary = User::factory()->create();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
    expect(fn () => $approve->handle($org, $member, $version->id, $right->id, 'Edition 1', true))->toThrow(AuthorizationException::class);
    MediaScan::where('asset_id', $version->asset_id)->delete();
    expect(fn () => $approve->handle($org, $membership, $version->id, $right->id, 'Edition 1', true))->toThrow(ValidationException::class);
    expect(DB::table('media_digital_releases')->count())->toBe(0);
});

it('denies eligibility when the exact right, latest scan, private bytes or seller scope fails', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    $read = app(EligibleDigitalReleases::class);
    $outside = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other Seller', 'other-seller');
    expect($read->find($outside->id, $release->id))->toBeNull();
    $wrongTenant = (array) DB::table('media_digital_releases')->where('id', $release->id)->first();
    unset($wrongTenant['id']);
    $wrongTenant['organization_id'] = $outside->id;
    expect(fn () => DB::table('media_digital_releases')->insert($wrongTenant))->toThrow(QueryException::class);
    $right->forceFill(['revoked_at' => now()])->save();
    expect($read->find($org->id, $release->id))->toBeNull();
    $right->forceFill(['revoked_at' => null])->save();
    $originalRights = $right->permitted_use;
    $right->forceFill(['permitted_use' => 'Internal review only'])->save();
    expect($read->find($org->id, $release->id))->toBeNull();
    $right->forceFill(['permitted_use' => $originalRights])->save();
    MediaScan::create(['organization_id' => $org->id, 'asset_id' => $version->asset_id, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'infected', 'scanned_at' => now()]);
    expect($read->find($org->id, $release->id))->toBeNull();
    MediaScan::create(['organization_id' => $org->id, 'asset_id' => $version->asset_id, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'clean', 'scanned_at' => now()]);
    expect($read->find($org->id, $release->id))->not->toBeNull();
    Storage::disk('local')->put($version->asset->object_key, 'Original downloae');
    expect($read->verifyStoredBytes($org->id, $release->id))->toBeNull();
    Storage::disk('local')->delete($version->asset->object_key);
    expect($read->find($org->id, $release->id))->toBeNull();
});

it('rejects altered original bytes and ordinary share or publication of the dedicated space', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    Storage::disk('local')->put($version->asset->object_key, 'Altered! download');
    expect(fn () => app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true))->toThrow(ValidationException::class);
    expect(fn () => ProjectPrivacy::ensureShareable($library, $item))->toThrow(ValidationException::class);
    $library->forceFill(['visibility' => 'public-capable', 'classification' => 'publishable'])->save();
    expect($library->allowsPublicCopies())->toBeFalse();
    $otherId = app(MediaSpaces::class)->ensureSpace($org->id, $membership->id, new MediaSpaceDefinition('other-private', 'Other private space', 'core', defaultFolders: ['Files']));
    $target = MediaLibrary::findOrFail($otherId)->folders()->sole();
    expect(fn () => app(MoveMediaItems::class)->handle($owner, [$item->id], $target))->toThrow(ValidationException::class);
    expect($item->refresh()->library_id)->toBe($library->id);
    app()->setLocale('fr');
    try {
        ProjectPrivacy::ensureShareable($library, $item);
        throw new LogicException('Release files unexpectedly shareable');
    } catch (ValidationException $exception) {
        expect($exception->errors()['item'])->toBe(['Les fichiers de vente privés ne peuvent pas être partagés par lien ordinaire.']);
    }
});

/** @return array{Organization,User,Membership,MediaLibrary,MediaItem,MediaVersion,MediaRight} */
function digitalReleaseFixture(): array
{
    Storage::fake('local');
    Storage::fake('public');
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Seller Studio', 'seller-studio');
    $membership = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $libraryId = app(MediaSpaces::class)->ensureSpace($org->id, $membership->id, new MediaSpaceDefinition('commerce-releases', 'Private release files', 'catalogue'));
    $library = MediaLibrary::findOrFail($libraryId);
    $ingest = app(LibraryIngest::class);
    $item = $ingest->file($org, $library, 'Packages', $membership, 'Guide', 'guide.txt', 'Original download')['item'];
    $evidence = $ingest->file($org, $library, 'Rights', $membership, 'Approval evidence', 'evidence.txt', 'Synthetic rights review evidence')['item'];
    $version = MediaVersion::with('asset')->findOrFail($item->current_version_id);
    $evidenceVersion = MediaVersion::findOrFail($evidence->current_version_id);
    foreach ([$version->asset_id, $evidenceVersion->asset_id] as $assetId) {
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $assetId, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'clean', 'scanned_at' => now()]);
    }
    $right = MediaRight::create(['organization_id' => $org->id, 'version_id' => $version->id, 'rights_holder' => 'Synthetic rightsholder', 'license' => 'Synthetic licence evidence', 'permitted_use' => 'Commercial distribution confirmed by fixture reviewer', 'public_use' => false, 'evidence_id' => $evidenceVersion->asset_id, 'starts' => now()->toDateString()]);

    return [$org, $owner, $membership, $library, $item, $version, $right];
}
