<?php

namespace App\Contracts\Media;

use Illuminate\Container\Attributes\Bind;

/**
 * Stable media keys instead of file paths. Pages and modules ask for a key
 * ("brand.logo.horizontal", "site.image.studio", "site.download.letterhead.en")
 * and get the published public URL the editor assigned in the media library,
 * or a static fallback when nothing is assigned. Implemented by the Media module.
 */
#[Bind(NullMediaSlots::class)]
interface MediaSlots
{
    /**
     * Every resolvable slot of the organisation in one batch, keyed by slot key.
     * Cached by the implementation; safe to call on every request.
     *
     * @return array<string, MediaSlot>
     */
    public function all(int $organizationId): array;

    /** One slot, or null when it is neither assigned nor has a static fallback. */
    public function resolve(int $organizationId, string $key): ?MediaSlot;

    /** Drops the cached batch after a publish, unpublish or slot change. */
    public function forget(int $organizationId): void;
}
