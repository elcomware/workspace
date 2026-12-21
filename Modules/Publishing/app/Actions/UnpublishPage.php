<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

/**
 * Takes a page off the website in every locale: its published revisions are
 * archived (history and drafts stay), so the public route returns 404.
 */
final class UnpublishPage
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Page $page): int
    {
        abort_unless($page->organization_id === $organization->id, 404);

        return DB::transaction(function () use ($organization, $actor, $page): int {
            $routeIds = PageRoute::query()
                ->where('organization_id', $organization->id)
                ->where('page_id', $page->id)
                ->lockForUpdate()
                ->pluck('id');

            $count = PageVersion::query()
                ->where('organization_id', $organization->id)
                ->whereIn('route_id', $routeIds)
                ->where('status', 'published')
                ->update(['status' => 'archived']);

            $this->audit->record($organization, $actor, 'page.unpublished', 'page', $page->id, ['versions' => $count]);

            return $count;
        });
    }
}
