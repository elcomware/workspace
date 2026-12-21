<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\BrandProfile;

final class CreateBrandProfile
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     name: string,
     *     logo_id: int|null,
     *     letterhead_id: int|null,
     *     footer: string,
     *     colors: array<string, mixed>,
     *     typography: array<string, mixed>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): BrandProfile
    {
        foreach (['logo_id', 'letterhead_id'] as $assetKey) {
            $assetId = $data[$assetKey];
            if ($assetId !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $assetId)) {
                throw ValidationException::withMessages([$assetKey => 'Selected asset does not belong to this organisation.']);
            }
        }

        return DB::transaction(function () use ($organization, $actor, $data): BrandProfile {
            $brand = BrandProfile::create([
                'organization_id' => $organization->id,
                'name' => trim($data['name']),
                'logo_id' => $data['logo_id'],
                'letterhead_id' => $data['letterhead_id'],
                'footer' => trim($data['footer']),
                'colors' => $data['colors'],
                'typography' => $data['typography'],
            ]);

            $this->audit->record($organization, $actor, 'documents.brand.created', 'brand_profile', $brand->id, [
                'name' => $brand->name,
            ]);

            return $brand;
        });
    }
}
