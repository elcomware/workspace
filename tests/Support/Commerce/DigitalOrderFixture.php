<?php

namespace Tests\Support\Commerce;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Media\Actions\ApproveDigitalRelease;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;

/** Real reviewed and clean-scanned synthetic private release. */
final class DigitalOrderFixture
{
    /** @return array{Organization,Membership,Offer,PreparedDigitalOffer,User} */
    public static function create(string $slug, bool $fakeStorage = true, string $taxRate = '0', ?int $accessDays = null): array
    {
        if ($fakeStorage) {
            Storage::fake('local');
            Storage::fake('public');
            config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        }
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic digital seller', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        [$offer, $prepared] = self::inOrganization($org, $actor, $taxRate, $accessDays);

        return [$org, $actor, $offer, $prepared, User::factory()->create()];
    }

    /** @return array{Offer,PreparedDigitalOffer} */
    public static function inOrganization(Organization $org, Membership $actor, string $taxRate = '0', ?int $accessDays = null): array
    {
        $libraryId = app(MediaSpaces::class)->ensureSpace($org->id, $actor->id, new MediaSpaceDefinition('commerce-releases', 'Private release files', 'catalogue'));
        $library = MediaLibrary::findOrFail($libraryId);
        $ingest = app(LibraryIngest::class);
        $item = $ingest->file($org, $library, 'Packages', $actor, 'Guide', 'guide.txt', 'Synthetic purchased file')['item'];
        $evidence = $ingest->file($org, $library, 'Rights', $actor, 'Rights', 'review.txt', 'Synthetic reviewed evidence')['item'];
        $version = MediaVersion::with('asset')->findOrFail($item->current_version_id);
        $evidenceVersion = MediaVersion::findOrFail($evidence->current_version_id);
        foreach ([$version->asset_id, $evidenceVersion->asset_id] as $asset) {
            MediaScan::create(['organization_id' => $org->id, 'asset_id' => $asset, 'engine' => 'fixture', 'signature_version' => 'test', 'result' => 'clean', 'scanned_at' => now()]);
        }
        $right = MediaRight::create(['organization_id' => $org->id, 'version_id' => $version->id, 'rights_holder' => 'Synthetic owner', 'license' => 'Synthetic review', 'permitted_use' => 'Commercial distribution reviewed', 'public_use' => false, 'evidence_id' => $evidenceVersion->asset_id, 'starts' => now()->toDateString()]);
        $release = app(ApproveDigitalRelease::class)->handle($org, $actor, $version->id, $right->id, 'Edition 1', true);
        $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 999, 'en' => ['title' => 'Synthetic template'], 'fr' => ['title' => 'Modèle test']], 'publish');
        $seller = app(LegalEntities::class)->primary($org->id);
        $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
            'mode' => 'digital', 'fulfilment' => 'template', 'access_window' => $accessDays === null ? 'non_expiring' : 'finite', 'access_days' => $accessDays, 'seller_id' => $seller?->id, 'currency' => 'XOF', 'minor_units' => 0,
            'net' => '1200', 'tax_rate' => $taxRate, 'tax_policy' => 'Synthetic test only', 'terms_version' => 'test-1',
            'scope_en' => 'One reviewed file', 'scope_fr' => 'Un fichier validé', 'terms_en' => 'Terms', 'terms_fr' => 'Conditions',
            'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addDay()->toDateString(), 'release_id' => $release->id,
        ], null);
        app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
        $prepared = app(PreparedDigitalOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', today()->toDateString());
        if ($prepared === null) {
            throw new LogicException('Synthetic prepared policy missing.');
        }

        return [$offer, $prepared];
    }
}
