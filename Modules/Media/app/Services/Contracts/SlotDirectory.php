<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\MediaSlot;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Media\NullMediaSlots;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Services\MediaStorage;

/**
 * Resolves slot keys to the public copies of the items assigned to them.
 * One cached batch per organisation; anything unassigned or unpublished falls
 * back to the static chrome of the Null binding.
 */
final class SlotDirectory implements MediaSlots
{
    /** Keys folded into their parent: parent suffix => attribute. */
    private const array FOLDED = ['.preview' => 'preview', '.poster' => 'poster', '.webm' => 'source'];

    private const int TTL = 3600;

    public function all(int $organizationId): array
    {
        /** @var array<string, array<string, mixed>> $raw */
        $raw = DB::transactionLevel() > 0
            ? $this->build($organizationId)
            : Cache::remember($this->cacheKey($organizationId), self::TTL, fn (): array => $this->build($organizationId));

        $out = (new NullMediaSlots)->all($organizationId);
        foreach ($raw as $key => $data) {
            $out[$key] = MediaSlot::fromArray($data);
        }

        return $out;
    }

    public function resolve(int $organizationId, string $key): ?MediaSlot
    {
        return $this->all($organizationId)[$key] ?? null;
    }

    public function forget(int $organizationId): void
    {
        $key = $this->cacheKey($organizationId);
        DB::afterCommit(static fn () => Cache::forget($key));
    }

    /** Site-relative when the disk serves from this app, so a changed host never breaks pages. */
    private function url(string $path): string
    {
        $url = Storage::disk(MediaStorage::PUBLIC_DISK)->url($path);
        $parts = parse_url($url);
        if (is_array($parts) && isset($parts['path']) && ($parts['host'] ?? null) === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            return $parts['path'];
        }

        return $url;
    }

    private function cacheKey(int $organizationId): string
    {
        return 'org:'.$organizationId.':media-slots:v3';
    }

    /** @return array<string, array<string, mixed>> */
    private function build(int $organizationId): array
    {
        $rows = DB::table('media_slot_assignments as sa')
            ->join('media_items as i', 'i.id', '=', 'sa.item_id')
            ->join('media_libraries as l', 'l.id', '=', 'i.library_id')
            ->join('media_versions as v', 'v.id', '=', 'i.current_version_id')
            ->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->where('sa.organization_id', $organizationId)
            ->whereNull('i.trashed_at')
            ->where('l.visibility', 'public-capable')
            ->get(['sa.slot_key', 'sa.item_id', 'i.current_version_id', 'a.original_name']);

        $versionIds = $rows->pluck('current_version_id')->filter()->values()->all();
        if ($versionIds === []) {
            return [];
        }

        $copies = DB::table('media_public_copies')->whereIn('version_id', $versionIds)->get()->groupBy('version_id');
        /** @var array<string, array<string, mixed>> $flat */
        $flat = [];
        foreach ($rows as $row) {
            $set = $copies->get($row->current_version_id);
            $original = $set?->firstWhere('preset', 'original');
            if ($original === null) {
                continue;
            }
            $variants = [];
            foreach ($set as $copy) {
                if ($copy->width_px !== null && str_starts_with((string) $copy->media_type, 'image/')) {
                    $variants[(int) $copy->width_px] = $this->url($copy->public_path);
                }
            }
            ksort($variants);
            $srcset = count($variants) > 1
                ? implode(', ', array_map(static fn (int $w, string $u): string => $u.' '.$w.'w', array_keys($variants), $variants))
                : null;
            $flat[$row->slot_key] = (new MediaSlot(
                key: $row->slot_key,
                url: $this->url($original->public_path),
                type: (string) $original->media_type,
                width: $original->width_px !== null ? (int) $original->width_px : null,
                height: $original->height_px !== null ? (int) $original->height_px : null,
                variants: $variants,
                srcset: $srcset,
                name: (string) $row->original_name,
            ))->toArray();
        }

        // Fold the companion keys (.preview, .poster, .webm) into their parent.
        foreach (array_keys($flat) as $key) {
            foreach (self::FOLDED as $suffix => $attr) {
                if (! str_ends_with($key, $suffix)) {
                    continue;
                }
                $parent = substr($key, 0, -strlen($suffix));
                if (! isset($flat[$parent])) {
                    continue;
                }
                if ($attr === 'source') {
                    $flat[$parent]['sources'][] = ['url' => $flat[$key]['url'], 'type' => $flat[$key]['type']];
                } else {
                    $flat[$parent][$attr] = $flat[$key]['url'];
                }
            }
        }

        return $flat;
    }
}
