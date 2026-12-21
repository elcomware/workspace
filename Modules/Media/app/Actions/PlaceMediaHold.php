<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaHold;
use Modules\Media\Models\MediaItem;

final class PlaceMediaHold
{
    public function handle(
        Organization $organization,
        MediaItem $item,
        Membership $actor,
        string $reason,
    ): MediaHold {
        if ($item->organization_id !== $organization->id || $actor->organization_id !== $organization->id) {
            throw new InvalidArgumentException('Item and actor must belong to the active organisation.');
        }

        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException('A legal hold requires a non-empty reason.');
        }

        return DB::transaction(static function () use ($organization, $item, $actor, $trimmed): MediaHold {
            $hold = MediaHold::create([
                'organization_id' => $organization->id,
                'item_id' => $item->id,
                'reason' => Str::limit($trimmed, 500, ''),
                'placed_by' => $actor->id,
                'placed_at' => now(),
                'released_by' => null,
                'released_at' => null,
            ]);

            MediaEvent::create([
                'organization_id' => $organization->id,
                'library_id' => $item->library_id,
                'item_id' => $item->id,
                'member_id' => $actor->id,
                'action' => 'trash',
                'outcome' => 'held',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => now(),
                'context' => ['hold_id' => $hold->id, 'reason' => $hold->reason],
            ]);

            return $hold;
        });
    }
}
