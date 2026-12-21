<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

final class PublishPageVersion
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, PageVersion $version): PageVersion
    {
        if ($version->organization_id !== $organization->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $actor, $version): PageVersion {
            PageRoute::query()->lockForUpdate()->findOrFail($version->route_id);
            $lockedVersion = PageVersion::query()->lockForUpdate()->findOrFail($version->id);

            // Switch the single published revision atomically while preserving history.
            PageVersion::query()
                ->where('organization_id', $organization->id)
                ->where('route_id', $lockedVersion->route_id)
                ->where('status', 'published')
                ->where('id', '!=', $lockedVersion->id)
                ->update(['status' => 'archived']);

            $lockedVersion->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

            $this->audit->record($organization, $actor, 'page_version.published', 'page_version', $lockedVersion->id, [
                'route_id' => $lockedVersion->route_id,
                'revision' => $lockedVersion->revision,
            ]);

            return $lockedVersion;
        });
    }
}
