<?php

namespace App\Support;

use App\Contracts\Catalogue\PublicProductCategory;
use App\Contracts\Publishing\PublishedEntry;

/** The public register and detail share the same, safe versioned presentation. */
final class PublicCatalogue
{
    public const IMAGE_KEYS = ['kit', 'console', 'atelier', 'school', 'studio', 'identity', 'technology', 'environment'];

    /**
     * @param  list<PublishedEntry>  $entries
     * @return list<array<string, mixed>>
     */
    public static function entries(array $entries, string $lang): array
    {
        $items = [];
        foreach (PublicOfferRoute::published($entries) as $entry) {
            $item = self::present($entry, $lang);
            if ($item !== null) {
                $items[] = array_intersect_key($item, array_flip(['id', 'title', 'summary', 'service', 'price', 'image', 'category', 'icon']));
            }
        }

        return $items;
    }

    /** @return array<string, mixed>|null */
    public static function present(PublishedEntry $entry, string $lang): ?array
    {
        if (! in_array($lang, PublicOfferRoute::languages($entry), true)) {
            return null;
        }
        $published = $entry->published;
        $copy = $published[$lang];
        $offer = ['id' => $entry->id];
        foreach (['title', 'summary', 'body', 'before', 'deliverables', 'after'] as $field) {
            $offer[$field] = is_string($copy[$field] ?? null) ? $copy[$field] : '';
        }
        $service = $published['service'] ?? null;
        $offer['service'] = in_array($service, ['identity', 'technology', 'environment'], true) ? $service : 'unsure';
        $price = $published['price'] ?? null;
        $offer['price'] = is_int($price) && $price > 0 ? $price : null;
        $image = $published['image'] ?? null;
        $offer['image'] = in_array($image, self::IMAGE_KEYS, true) ? $image : null;
        $offer['category'] = PublicProductCategory::fromContent($published['product_category'] ?? null)?->value;
        $offer['icon'] = is_string($published['icon'] ?? null) ? $published['icon'] : 'briefcase';

        return $offer;
    }
}
