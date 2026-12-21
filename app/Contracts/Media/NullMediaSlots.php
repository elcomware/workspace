<?php

namespace App\Contracts\Media;

/** Static chrome fallbacks that ship in public/ so pre-login screens never break. */
final class NullMediaSlots implements MediaSlots
{
    /** @var array<string, string> */
    public const array FALLBACKS = [
        'brand.logo.horizontal' => '/brand/logo.svg',
        'brand.logo.horizontal.inverse' => '/brand/logo-inverse.svg',
    ];

    public function all(int $organizationId): array
    {
        $out = [];
        foreach (self::FALLBACKS as $key => $url) {
            $out[$key] = new MediaSlot($key, $url, 'image/svg+xml');
        }

        return $out;
    }

    public function resolve(int $organizationId, string $key): ?MediaSlot
    {
        $url = self::FALLBACKS[$key] ?? null;

        return $url === null ? null : new MediaSlot($key, $url, 'image/svg+xml');
    }

    public function forget(int $organizationId): void {}
}
