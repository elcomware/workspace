<?php

namespace Modules\Media\Services;

use App\Contracts\Media\MediaSlots;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaSlotAssignment;

/** Assigns library items to stable slot keys ("Used as") and lists what an item can take. */
final class SlotAssignments
{
    public function __construct(
        private readonly SlotCatalogue $catalogue,
        private readonly PublicCopies $copies,
        private readonly MediaSlots $slots,
    ) {}

    /**
     * What the inspector shows: current assignments and assignable slots.
     *
     * @return array{assigned: list<array{key: string, label: string}>, options: list<array{key: string, label: string, group: string, taken_by: string|null}>, can_assign: bool, reason: string|null}
     */
    public function forItem(MediaItem $item, MediaLibrary $library, bool $published): array
    {
        $assigned = [];
        foreach (MediaSlotAssignment::query()->where('item_id', $item->id)->orderBy('slot_key')->get() as $row) {
            $assigned[] = ['key' => $row->slot_key, 'label' => $this->catalogue->find($row->slot_key)['label'] ?? $row->slot_key];
        }

        $canAssign = $library->allowsPublicCopies() && $published && $item->trashed_at === null;
        $reason = null;
        if (! $library->allowsPublicCopies()) {
            $reason = 'Only publishable spaces can supply public slots.';
        } elseif (! $published) {
            $reason = 'Publish this item first.';
        }

        $options = [];
        if ($canAssign) {
            $holders = MediaSlotAssignment::query()
                ->where('media_slot_assignments.organization_id', $item->organization_id)
                ->join('media_items', 'media_items.id', '=', 'media_slot_assignments.item_id')
                ->pluck('media_items.title', 'media_slot_assignments.slot_key');
            foreach ($this->catalogue->definitions() as $key => $def) {
                if ($def['kind'] !== $item->kind) {
                    continue;
                }
                $taken = $holders[$key] ?? null;
                $options[] = ['key' => $key, 'label' => $def['label'], 'group' => $def['group'], 'taken_by' => $taken !== null && ! collect($assigned)->contains('key', $key) ? (string) $taken : null];
            }
        }

        return ['assigned' => $assigned, 'options' => $options, 'can_assign' => $canAssign, 'reason' => $reason];
    }

    public function assign(User $actor, MediaItem $item, string $key, ?int $memberId = null): void
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);
        $this->assertAssignable($item, $library, $key);
        $this->put($item, $key, $memberId);
    }

    /** Assigns without a user check; the same safety rules apply. Used by seeding and media:doctor. */
    public function put(MediaItem $item, string $key, ?int $memberId = null): void
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        $this->assertAssignable($item, $library, $key);

        MediaSlotAssignment::query()->updateOrCreate(
            ['organization_id' => $item->organization_id, 'slot_key' => $key],
            ['item_id' => $item->id, 'assigned_by' => $memberId],
        );
        $this->slots->forget($item->organization_id);
    }

    public function release(User $actor, MediaItem $item, string $key): void
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);
        MediaSlotAssignment::query()->where('organization_id', $item->organization_id)->where('slot_key', $key)->where('item_id', $item->id)->delete();
        $this->slots->forget($item->organization_id);
    }

    private function assertAssignable(MediaItem $item, MediaLibrary $library, string $key): void
    {
        $def = $this->catalogue->find($key);
        if ($def === null) {
            throw ValidationException::withMessages(['slot_key' => 'Unknown slot.']);
        }
        if (! $library->allowsPublicCopies()) {
            throw ValidationException::withMessages(['slot_key' => 'Only items in publishable spaces can fill public slots.']);
        }
        if ($item->trashed_at !== null || ! $this->copies->isPublished($item)) {
            throw ValidationException::withMessages(['slot_key' => 'Publish the item before assigning it to a slot.']);
        }
        if ($def['kind'] !== $item->kind) {
            throw ValidationException::withMessages(['slot_key' => 'This slot takes '.$def['kind'].' items.']);
        }
        DB::table('media_items')->where('id', $item->id)->exists() || throw ValidationException::withMessages(['slot_key' => 'Item not found.']);
    }
}
