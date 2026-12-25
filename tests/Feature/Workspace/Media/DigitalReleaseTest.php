<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Commerce\NullDigitalReleaseChoices;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\PrivateDigitalDeliveryWitness;
use App\Contracts\Commerce\PrivateDigitalDownloads;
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
use Modules\Media\Models\MediaGrant;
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
    // The expected constraint rejection must roll back its own savepoint on PostgreSQL.
    expect(fn () => DB::transaction(fn () => DB::table('media_digital_releases')->insert($wrongTenant)))->toThrow(QueryException::class);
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

it('rechecks exact approved release metadata under a database transaction without object storage I/O', function () {
    [$org, , $membership, , , $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    $read = app(EligibleDigitalReleases::class);
    $original = $read->find($org->id, $release->id);
    expect($original)->not->toBeNull();
    // No disk manager call is allowed in the DB-only authority, including exists, size or byte reads.
    $storage = Storage::getFacadeRoot();
    Storage::shouldReceive('disk')->never();
    try {
        expect(DB::transaction(fn () => $read->findDatabaseMetadata($org->id, $release->id)))->toEqual($original);
        expect(DB::transaction(fn () => $read->findDatabaseMetadata($org->id + 99999, $release->id)))->toBeNull();
        $right->forceFill(['revoked_at' => now()])->save();
        expect(DB::transaction(fn () => $read->findDatabaseMetadata($org->id, $release->id)))->toBeNull();
        $right->forceFill(['revoked_at' => null])->save();
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $version->asset_id, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'infected', 'scanned_at' => now()]);
        expect(DB::transaction(fn () => $read->findDatabaseMetadata($org->id, $release->id)))->toBeNull();
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $version->asset_id, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'clean', 'scanned_at' => now()]);
        expect(DB::transaction(fn () => $read->findDatabaseMetadata($org->id, $release->id)))->toEqual($original);
    } finally {
        Storage::swap($storage);
    }
    Storage::disk('local')->delete($version->asset->object_key);
    expect($read->findDatabaseMetadata($org->id, $release->id))->toEqual($original); // Metadata is not availability proof.
    expect($read->find($org->id, $release->id))->toBeNull()->and($read->verifyStoredBytes($org->id, $release->id))->toBeNull();
    app(WithdrawDigitalRelease::class)->handle($org, $membership, $release->id);
    expect($read->findDatabaseMetadata($org->id, $release->id))->toBeNull();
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

it('lists only reviewed metadata candidates in the current authorized release space, with bounded pages', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $approve = app(ApproveDigitalRelease::class);
    $first = $approve->handle($org, $membership, $version->id, $right->id, 'Book 01', true);
    for ($i = 2; $i <= 27; $i++) {
        $approve->handle($org, $membership, $version->id, $right->id, sprintf('Book %02d', $i), true);
    }
    $withdrawn = $approve->handle($org, $membership, $version->id, $right->id, 'Book withdrawn', true);
    app(WithdrawDigitalRelease::class)->handle($org, $membership, $withdrawn->id);
    $choices = app(DigitalReleaseChoices::class);
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $page = $choices->page($owner, $org, 'book');
    expect($page->options)->toHaveCount(25)
        ->and($page->nextBeforeId)->toBe($page->options[24]->id)
        ->and($queries)->toBeLessThan(15)
        ->and(array_keys(get_object_vars($page->options[0])))->toBe(['id', 'label', 'revision']);
    $tail = $choices->page($owner, $org, 'Book', $page->nextBeforeId);
    expect($tail->options)->toHaveCount(2)
        ->and($tail->options[1]->id)->toBe($first->id)
        ->and($tail->nextBeforeId)->toBeNull()
        ->and($choices->page($owner, $org, '%')->options)->toBe([])
        ->and($choices->canSelect($owner, $org, $first->id))->toBeTrue()
        ->and($choices->canSelect($owner, $org, $withdrawn->id))->toBeFalse();
    // Choice lists are review metadata, not verified availability. Current approval rechecks the actual file.
    Storage::disk('local')->delete($version->asset->object_key);
    expect($choices->canSelect($owner, $org, $first->id))->toBeTrue()
        ->and(app(EligibleDigitalReleases::class)->find($org->id, $first->id))->toBeNull();
});

it('reveals no release candidates outside the verified actor permission and current library scope', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Product 1', true);
    $choices = app(DigitalReleaseChoices::class);
    $ordinary = User::factory()->create();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
    $outside = User::factory()->create();
    $foreign = app(BootstrapOrganization::class)->handle($outside, 'Other Seller', 'other-seller');
    expect($choices->page($ordinary, $org)->options)->toBe([])
        ->and($choices->canSelect($ordinary, $org, $release->id))->toBeFalse()
        ->and($choices->page($outside, $org)->options)->toBe([])
        ->and($choices->canSelect($outside, $org, $release->id))->toBeFalse()
        ->and($choices->canSelect($outside, $foreign, $release->id))->toBeFalse();
    // Global catalogue permission alone, or a grant to a single item, is not the whole release-library scope.
    $role = DB::table('roles')->insertGetId(['organization_id' => $org->id, 'code' => 'test_catalogue_manager', 'title' => 'Catalogue manager']);
    $permission = DB::table('permissions')->where('organization_id', $org->id)->where('code', 'catalogue.manage')->value('id');
    DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $permission]);
    DB::table('role_assignments')->insert(['organization_id' => $org->id, 'member_id' => $member->id, 'role_id' => $role, 'granted_by' => $membership->id, 'starts' => now()->subMinute()]);
    expect(app(AccessControl::class)->hasPermission($ordinary, $org, 'catalogue.manage'))->toBeTrue()
        ->and($choices->page($ordinary, $org)->options)->toBe([]);
    MediaGrant::create(['organization_id' => $org->id, 'library_id' => $library->id, 'item_id' => $item->id, 'member_id' => $member->id, 'action' => 'list', 'effect' => 'allow', 'granted_by' => $membership->id, 'starts_at' => now()->subMinute()]);
    expect($choices->page($ordinary, $org)->options)->toBe([])->and($choices->canSelect($ordinary, $org, $release->id))->toBeFalse();
    $owner->forceFill(['email_verified_at' => null])->save();
    expect($choices->page($owner, $org)->options)->toBe([]);
    $owner->forceFill(['email_verified_at' => now()])->save();
    $library->forceFill(['archived_at' => now()])->save();
    expect($choices->page($owner, $org)->options)->toBe([])
        ->and($choices->canSelect($owner, $org, $release->id))->toBeFalse();
    $null = new NullDigitalReleaseChoices;
    expect($null->page($owner, $org)->options)->toBe([])->and($null->canSelect($owner, $org, $release->id))->toBeFalse();
});

it('prepares only the same verified private release bytes under a current buyer witness', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    $buyer = User::factory()->create();
    $this->actingAs($buyer);
    $delivery = app(PrivateDigitalDownloads::class);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    $pin = app(EligibleDigitalReleases::class)->find($org->id, $release->id);
    $witness = new PrivateDigitalDeliveryWitness($org->id, $buyer->id, 1, 1, 1, 1, $pin, FulfilmentKind::Template);
    $authority = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $authority->shouldReceive('current')->with($org, $buyer, 1)->twice()->andReturn($witness);
    app()->instance(PrivateDigitalDeliveryAuthority::class, $authority);
    $prepared = app(PrivateDigitalDownloads::class)->prepare($org, $buyer, 1);
    expect($prepared)->not->toBeNull()->and(json_encode($prepared))->toBe('[]');
    // Later object replacement cannot change the private bytes already prepared.
    Storage::disk('local')->put($version->asset->object_key, 'Different payload');
    $target = fopen('php://temp', 'w+b');
    expect($prepared->copyTo($target))->toBe(strlen('Original download'))
        ->and($prepared->copyTo($target))->toBeFalse();
    rewind($target);
    expect(stream_get_contents($target))->toBe('Original download');
    fclose($target);
});

it('denies missing or corrupted private bytes and a stale or withdrawn grant witness after preparation', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    $buyer = User::factory()->create();
    $this->actingAs($buyer);
    $pin = app(EligibleDigitalReleases::class)->find($org->id, $release->id);
    $witness = new PrivateDigitalDeliveryWitness($org->id, $buyer->id, 1, 1, 1, 1, $pin, FulfilmentKind::Template);
    $authority = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $authority->shouldReceive('current')->with($org, $buyer, 1)->andReturn($witness);
    app()->instance(PrivateDigitalDeliveryAuthority::class, $authority);
    $delivery = app(PrivateDigitalDownloads::class);
    $path = $version->asset->object_key;
    Storage::disk('local')->put($path, str_repeat('X', $pin->bytes));
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    Storage::disk('local')->delete($path);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    Storage::disk('local')->put($path, 'Original download');
    $evidence = MediaVersion::with('asset')->where('asset_id', $right->evidence_id)->sole()->asset;
    Storage::disk('local')->put($evidence->object_key, str_repeat('X', $evidence->bytes));
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    Storage::disk('local')->put($evidence->object_key, 'Synthetic rights review evidence');
    config(['commerce-delivery.max_bytes' => 4]);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    config(['commerce-delivery.max_bytes' => 1024 * 1024 * 1024]);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    config(['commerce-delivery.max_bytes' => 1024]);
    $stale = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $stale->shouldReceive('current')->with($org, $buyer, 1)->twice()->andReturn($witness, null);
    app()->instance(PrivateDigitalDeliveryAuthority::class, $stale);
    expect(app(PrivateDigitalDownloads::class)->prepare($org, $buyer, 1))->toBeNull();
    $withdrawn = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $withdrawn->shouldReceive('current')->with($org, $buyer, 1)->twice()->andReturnUsing(fn () => $witness, function () use ($org, $membership, $release, $witness) {
        app(WithdrawDigitalRelease::class)->handle($org, $membership, $release->id);

        return $witness;
    });
    app()->instance(PrivateDigitalDeliveryAuthority::class, $withdrawn);
    expect(app(PrivateDigitalDownloads::class)->prepare($org, $buyer, 1))->toBeNull();
});

it('allows an approved synthetic installer attachment only for a software release witness', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $version->asset->forceFill(['media_type' => 'application/octet-stream', 'original_name' => 'installer.msi'])->save();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Installer 1', true);
    $buyer = User::factory()->create();
    $this->actingAs($buyer);
    $pin = app(EligibleDigitalReleases::class)->find($org->id, $release->id);
    $template = new PrivateDigitalDeliveryWitness($org->id, $buyer->id, 1, 1, 1, 1, $pin, FulfilmentKind::Template);
    $software = new PrivateDigitalDeliveryWitness($org->id, $buyer->id, 1, 1, 1, 1, $pin, FulfilmentKind::Software);
    $authority = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $authority->shouldReceive('current')->with($org, $buyer, 1)->times(3)->andReturn($template, $software, $software);
    app()->instance(PrivateDigitalDeliveryAuthority::class, $authority);
    $delivery = app(PrivateDigitalDownloads::class);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
    $download = $delivery->prepare($org, $buyer, 1);
    expect($download)->not->toBeNull()->and($download->mediaType)->toBe('application/octet-stream')->and($download->filename)->toBe('download.msi');
    $download->close();
    expect(fn () => serialize($download))->toThrow(LogicException::class);
    $this->actingAs(User::factory()->create());
    expect($delivery->prepare($org, $buyer, 1))->toBeNull();
});

it('rejects wrong buyer, seller and exact release version witnesses before private attachment preparation', function () {
    [$org, $owner, $membership, $library, $item, $version, $right] = digitalReleaseFixture();
    $release = app(ApproveDigitalRelease::class)->handle($org, $membership, $version->id, $right->id, 'Edition 1', true);
    $buyer = User::factory()->create();
    $this->actingAs($buyer);
    $pin = app(EligibleDigitalReleases::class)->find($org->id, $release->id);
    $badVersion = new DigitalRelease($pin->id, $pin->organizationId, $pin->versionId + 1, $pin->assetId, $pin->revision, $pin->sha256, $pin->bytes, $pin->mediaType, $pin->label);
    $foreign = new PrivateDigitalDeliveryWitness($org->id + 1, $buyer->id, 1, 1, 1, 1, $pin, FulfilmentKind::Template);
    $otherBuyer = new PrivateDigitalDeliveryWitness($org->id, $owner->id, 1, 1, 1, 1, $pin, FulfilmentKind::Template);
    $wrongVersion = new PrivateDigitalDeliveryWitness($org->id, $buyer->id, 1, 1, 1, 1, $badVersion, FulfilmentKind::Template);
    $authority = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $authority->shouldReceive('current')->with($org, $buyer, 1)->times(3)->andReturn($foreign, $otherBuyer, $wrongVersion);
    app()->instance(PrivateDigitalDeliveryAuthority::class, $authority);
    $delivery = app(PrivateDigitalDownloads::class);
    expect($delivery->prepare($org, $buyer, 1))->toBeNull()
        ->and($delivery->prepare($org, $buyer, 1))->toBeNull()
        ->and($delivery->prepare($org, $buyer, 1))->toBeNull();
});
