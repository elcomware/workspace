<?php

namespace App\Support;

use App\Contracts\Media\MediaSlot;
use App\Contracts\Media\MediaSlots;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;

/**
 * The media slots of the public-site organisation (logos, website images,
 * film, downloads), resolved in one cached batch per request. Shared with
 * every Inertia page and exposed to CSS as custom properties.
 */
final class PublicSiteSlots
{
    /** @return array<string, MediaSlot> */
    public static function all(): array
    {
        $orgId = Cache::remember('media:public-site-org', 600, static fn (): int => (int) Organization::query()
            ->where('slug', config('app.public_site_organization', 'elcomware-studio'))->value('id'));
        if ($orgId === 0) {
            return app(MediaSlots::class)->all(0);
        }

        return app(MediaSlots::class)->all($orgId);
    }

    /** @return array<string, array<string, mixed>> */
    public static function toProps(): array
    {
        return array_map(static fn (MediaSlot $slot): array => $slot->toArray(), self::all());
    }

    /**
     * ":root{--slot-brand-echo:url(...);--slot-site-image-studio-w1024:url(...)}"
     * for CSS backgrounds that cannot read Inertia props.
     */
    public static function cssVariables(): string
    {
        $rules = [];
        foreach (self::all() as $key => $slot) {
            if (! str_starts_with($slot->type, 'image/')) {
                continue;
            }
            $name = '--slot-'.str_replace('.', '-', $key);
            $rules[] = $name.':url("'.$slot->url.'")';
            foreach ($slot->variants as $width => $url) {
                $rules[] = $name.'-w'.$width.':url("'.$url.'")';
            }
        }

        return $rules === [] ? '' : ':root{'.implode(';', $rules).'}';
    }
}
