<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\BrandProfile;

/**
 * Creates or updates a team letterhead. A document type can default to one
 * letterhead only, so claiming a type removes it from the others.
 */
final class SaveLetterhead
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{name: string, organisation: string, address: string, contact: string, footer: string, ink: string, accent: string, typeface: string, layout: string, logoItem?:int, logo: string, uses: list<string>}  $data
     */
    public function handle(Organization $organization, Membership $actor, ?BrandProfile $brand, array $data): BrandProfile
    {
        return DB::transaction(function () use ($organization, $actor, $brand, $data): BrandProfile {
            $logo = empty($data['logoItem']) ? null : app(MediaSelections::class)->resolve($actor, 'brand', $data['logoItem']);
            $values = [
                'name' => trim($data['name']),
                'organisation' => trim($data['organisation']),
                'address' => trim($data['address']),
                'contact' => trim($data['contact']),
                'footer' => trim($data['footer']),
                'colors' => ['primary' => $data['ink'], 'accent' => $data['accent']],
                'typography' => ['body' => $data['typeface']],
                'layout' => $data['layout'],
                'logo_media' => $logo, 'logo_id' => $logo['asset_id'] ?? null, 'logo' => $logo['url'] ?? $data['logo'],
                'uses' => array_values(array_unique($data['uses'])),
            ];

            if ($brand === null) {
                $brand = BrandProfile::create(['organization_id' => $organization->id, 'letterhead_id' => null, ...$values]);
            } else {
                $brand->forceFill($values)->save();
            }

            if ($values['uses'] !== []) {
                $others = BrandProfile::query()
                    ->where('organization_id', $organization->id)
                    ->whereKeyNot($brand->id)
                    ->whereNotNull('uses')
                    ->get();
                foreach ($others as $other) {
                    $kept = array_values(array_diff($other->uses ?? [], $values['uses']));
                    if ($kept !== ($other->uses ?? [])) {
                        $other->forceFill(['uses' => $kept])->save();
                    }
                }
            }

            $this->audit->record($organization, $actor, 'documents.brand.saved', 'brand_profile', $brand->id, ['name' => $brand->name]);

            return $brand;
        });
    }
}
