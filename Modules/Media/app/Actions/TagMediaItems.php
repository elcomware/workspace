<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaTag;

final class TagMediaItems
{
    /** @param  list<int>  $itemIds */
    public function attach(User $actor, array $itemIds, string $label): int
    {
        $clean = trim(ltrim($label, '#'));
        if ($clean === '') {
            return 0;
        }

        $items = MediaItem::query()->whereIn('id', $itemIds)->whereNull('trashed_at')->get();
        $tagged = 0;
        foreach ($items as $item) {
            $library = MediaLibrary::query()->find($item->library_id);
            if (! $library instanceof MediaLibrary || ! Gate::forUser($actor)->allows('createFolder', $library)) {
                continue;
            }
            $tag = MediaTag::query()->firstOrCreate([
                'organization_id' => $item->organization_id,
                'label' => mb_substr($clean, 0, 100),
            ]);
            $item->tags()->syncWithoutDetaching([$tag->id => ['organization_id' => $item->organization_id]]);
            $tagged++;
        }

        return $tagged;
    }
}
