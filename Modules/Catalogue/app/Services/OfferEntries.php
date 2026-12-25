<?php

namespace Modules\Catalogue\Services;

use App\Contracts\Catalogue\PublicProductCategory;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPrice;
use Modules\Catalogue\Models\OfferPublication;

/**
 * Maps offers onto the prototype's "offer" CMS records: a bilingual draft, the
 * published copy visitors see and the replaced publications.
 */
final class OfferEntries
{
    public const LANGS = ['en', 'fr'];

    public const IMAGES = ['kit', 'console', 'atelier', 'school', 'studio', 'identity', 'technology', 'environment'];

    public const SERVICES = ['identity', 'technology', 'environment'];

    public const SCOPE = ['before', 'deliverables', 'after'];

    /**
     * Needs prices and publications loaded.
     *
     * @return array<string, mixed>
     */
    public static function entry(Offer $offer): array
    {
        $fallback = self::fromColumns($offer);
        $history = $offer->publications->take(8)->map(fn (OfferPublication $p): array => [
            'at' => $p->replaced_at->toIso8601String(),
            'content' => self::normalise($p->content, $fallback),
        ])->values()->all();

        return [
            'id' => (string) $offer->id,
            'kind' => 'offer',
            'draft' => self::normalise($offer->draft_content ?? $offer->published_content, $fallback),
            // Offers created before bilingual copy existed are live when active.
            'published' => $offer->published_content !== null
                ? self::normalise($offer->published_content, $fallback)
                : ($offer->active && $offer->draft_content === null ? $fallback : null),
            'publishedAt' => $offer->published_at?->toIso8601String(),
            'history' => $history,
            'updated' => $offer->updated_at->toIso8601String(),
        ];
    }

    /**
     * Content of an offer created before bilingual copy existed.
     *
     * @return array<string, mixed>
     */
    private static function fromColumns(Offer $offer): array
    {
        $today = now()->toDateString();
        $price = $offer->prices->first(fn (OfferPrice $p): bool => $p->effective_from->toDateString() <= $today
            && ($p->effective_to === null || $p->effective_to->toDateString() >= $today));
        $copy = [
            'title' => $offer->name,
            'summary' => $offer->description,
            'body' => '',
            'before' => $offer->before_sale,
            'deliverables' => '',
            'after' => $offer->after_sale,
        ];

        return [
            'en' => $copy,
            'fr' => ['title' => '', 'summary' => '', 'body' => '', 'before' => '', 'deliverables' => '', 'after' => ''],
            'image' => 'studio',
            'service' => 'identity',
            'price' => $price instanceof OfferPrice ? (int) round((float) $price->amount) : 0,
            'icon' => 'compass',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    public static function normalise(?array $content, array $fallback): array
    {
        $content ??= $fallback;
        $result = [
            'image' => in_array($content['image'] ?? null, self::IMAGES, true) ? $content['image'] : 'studio',
            'service' => in_array($content['service'] ?? null, self::SERVICES, true) ? $content['service'] : 'identity',
            'price' => max(0, (int) ($content['price'] ?? 0)),
            'icon' => is_string($content['icon'] ?? null) ? $content['icon'] : 'compass',
        ];
        $category = PublicProductCategory::fromContent($content['product_category'] ?? null);
        if ($category !== null) {
            $result['product_category'] = $category->value;
        }
        foreach (self::LANGS as $lang) {
            $copy = is_array($content[$lang] ?? null) ? $content[$lang] : [];
            $result[$lang] = [];
            foreach (['title', 'summary', 'body', ...self::SCOPE] as $field) {
                $result[$lang][$field] = is_string($copy[$field] ?? null) ? $copy[$field] : '';
            }
        }

        return $result;
    }
}
