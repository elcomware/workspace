<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Media\Models\MediaAttachment;
use Modules\Media\Models\MediaVersion;

final class AttachMediaToRecord
{
    /**
     * @param  array<string, mixed>|null  $crop
     */
    public function handle(
        MediaVersion $version,
        string $mediableType,
        int $mediableId,
        string $collection,
        int $position = 0,
        ?Membership $actor = null,
        ?string $labelOverride = null,
        ?array $crop = null,
    ): MediaAttachment {
        // Any record type a module has registered in the morph map can carry media; people cannot.
        if ($mediableType === 'user' || Relation::getMorphedModel($mediableType) === null) {
            throw new InvalidArgumentException("Unsupported mediable type alias: {$mediableType}.");
        }

        if ($mediableId <= 0 || $position < 0) {
            throw new InvalidArgumentException('Invalid attachment target or position.');
        }

        if ($actor !== null && $actor->organization_id !== $version->organization_id) {
            throw new InvalidArgumentException('Actor must belong to the same organisation as the media version.');
        }

        return DB::transaction(static fn (): MediaAttachment => MediaAttachment::create([
            'organization_id' => $version->organization_id,
            'version_id' => $version->id,
            'mediable_type' => $mediableType,
            'mediable_id' => $mediableId,
            'collection' => trim($collection),
            'position' => $position,
            'attached_by' => $actor?->id,
            'label_override' => $labelOverride,
            'crop' => $crop,
        ]));
    }
}
