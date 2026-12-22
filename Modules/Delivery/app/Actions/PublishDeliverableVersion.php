<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;

final class PublishDeliverableVersion
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Deliverable $deliverable, int $fileId): DeliverableVersion
    {
        if ($deliverable->organization_id !== $organization->id) {
            abort(404);
        }

        if (! app(MediaAssets::class)->exists($organization->id, (int) $fileId)) {
            throw ValidationException::withMessages(['file_id' => 'Selected file asset does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $deliverable, $fileId): DeliverableVersion {
            // Both upload publication and the board's AddVersion serialize on the parent,
            // including the first revision (there may be no child rows to lock yet).
            $current = Deliverable::query()->where('organization_id', $organization->id)
                ->whereKey($deliverable->id)->lockForUpdate()->firstOrFail();
            $maxRev = DeliverableVersion::query()
                ->where('organization_id', $organization->id)
                ->where('deliverable_id', $current->id)
                ->max('revision');

            $revision = (is_numeric($maxRev) ? (int) $maxRev : 0) + 1;

            $version = DeliverableVersion::create([
                'organization_id' => $organization->id,
                'deliverable_id' => $current->id,
                'revision' => $revision,
                'file_id' => $fileId,
                'published_by' => $actor->id,
                'published_at' => now(),
            ]);

            $current->forceFill(['status' => 'in_review'])->save();

            $this->audit->record($organization, $actor, 'delivery.deliverable_version.published', 'deliverable_version', $version->id, [
                'deliverable_id' => $current->id,
                'revision' => $revision,
                'file_id' => $fileId,
            ]);

            return $version;
        });
    }
}
