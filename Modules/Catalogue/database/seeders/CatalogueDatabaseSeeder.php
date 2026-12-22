<?php

namespace Modules\Catalogue\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPrice;
use Modules\Catalogue\Models\ServiceGroup;

/**
 * Idempotent demo catalogue for elcomware-studio: the prototype's nine offers
 * with bilingual published copy and a current FCFA starting price.
 */
class CatalogueDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        if ($organization === null) {
            return;
        }

        $groups = [
            'identity' => 'Brand & identity',
            'technology' => 'Websites, software & spaces',
            'environment' => 'Installation & training',
        ];

        /** @var list<array{id: string, published: array<string, mixed>, updated: string}> $offers */
        $offers = json_decode((string) file_get_contents(__DIR__.'/data/offers.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($offers as $row) {
            $content = $row['published'];
            $service = array_key_exists($content['service'], $groups) ? $content['service'] : 'identity';
            $group = ServiceGroup::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'code' => $service],
                ['name' => $groups[$service], 'description' => $groups[$service], 'strategy' => 'independent'],
            );
            $code = str_replace('-', '_', $row['id']);

            $offer = Offer::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'code' => $code],
                [
                    'group_id' => $group->id,
                    'name' => $content['en']['title'],
                    'description' => $content['en']['summary'],
                    'before_sale' => $content['en']['before'] ?? '',
                    'after_sale' => $content['en']['after'] ?? '',
                    'delivery_kind' => 'service',
                    'active' => true,
                ],
            );
            if ($offer->published_content === null && $offer->draft_content === null) {
                $offer->update([
                    'draft_content' => $content,
                    'published_content' => $content,
                    'published_at' => $row['updated'],
                    'active' => true,
                ]);
            }

            OfferPrice::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'offer_id' => $offer->id, 'currency' => 'XOF', 'effective_from' => '2026-01-01', 'unit' => 'project'],
                ['amount' => $content['price'], 'effective_to' => null],
            );
        }
    }
}
