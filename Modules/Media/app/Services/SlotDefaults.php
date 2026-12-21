<?php

namespace Modules\Media\Services;

use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaSlotAssignment;

/**
 * Fills required slots from the library by their default file name: the
 * official brand kit and the website assets. Never overwrites an assignment
 * an editor made, and only ever uses items in public-capable spaces.
 */
final class SlotDefaults
{
    public function __construct(
        private readonly SlotCatalogue $catalogue,
        private readonly SlotAssignments $assignments,
        private readonly PublicCopies $copies,
        private readonly MediaStorage $storage,
    ) {}

    /**
     * Slot keys that are unassigned, or assigned to something that no longer resolves.
     *
     * @return list<string>
     */
    public function unresolved(int $organizationId): array
    {
        $assigned = MediaSlotAssignment::query()
            ->where('media_slot_assignments.organization_id', $organizationId)
            ->join('media_items', 'media_items.id', '=', 'media_slot_assignments.item_id')
            ->whereNull('media_items.trashed_at')
            ->join('media_public_copies as pc', function ($j): void {
                $j->on('pc.version_id', '=', 'media_items.current_version_id')->where('pc.preset', '=', 'original');
            })
            ->pluck('media_slot_assignments.slot_key')
            ->all();

        $out = [];
        foreach ($this->catalogue->definitions() as $key => $def) {
            if ($def['required'] && ! in_array($key, $assigned, true)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * Publishes and assigns the default file of every unresolved slot.
     *
     * @return list<string> keys that were assigned
     */
    public function assign(int $organizationId, ?int $memberId = null): array
    {
        $byName = $this->itemsByFilename($organizationId);
        $done = [];
        foreach ($this->unresolved($organizationId) as $key) {
            $def = $this->catalogue->find($key);
            $file = $def['default'] ?? null;
            if ($file === null) {
                continue;
            }
            $item = $byName[$this->storage->sanitizeFilename($file)] ?? null;
            if (! $item instanceof MediaItem) {
                continue;
            }
            if (! $this->copies->isPublished($item)) {
                $this->copies->publish($item);
            }
            $this->assignments->put($item, $key, $memberId);
            $done[] = $key;
        }

        return $done;
    }

    /**
     * Items of public-capable spaces by sanitised original filename (first wins).
     *
     * @return array<string, MediaItem>
     */
    private function itemsByFilename(int $organizationId): array
    {
        $libraryIds = MediaLibrary::query()->where('organization_id', $organizationId)
            ->where('visibility', 'public-capable')->where('classification', 'publishable')->whereNull('scope_type')
            ->where('restricted_root', false)->pluck('id')->all();

        $rows = DB::table('media_items as i')
            ->join('media_versions as v', 'v.id', '=', 'i.current_version_id')
            ->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->whereIn('i.library_id', $libraryIds)
            ->whereNull('i.trashed_at')
            ->orderBy('i.id')
            ->get(['i.id', 'a.original_name']);

        $ids = [];
        foreach ($rows as $row) {
            $ids[$this->storage->sanitizeFilename((string) $row->original_name)] ??= (int) $row->id;
        }
        $items = MediaItem::query()->whereIn('id', array_values($ids))->get()->keyBy('id');

        $out = [];
        foreach ($ids as $name => $id) {
            if ($items->has($id)) {
                $out[$name] = $items[$id];
            }
        }

        return $out;
    }
}
