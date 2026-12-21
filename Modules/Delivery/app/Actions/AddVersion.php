<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;

/**
 * Adds a deliverable version from a link and/or description (v11 "Add a
 * version" / "New revision"). A title matching an existing deliverable adds
 * its next revision. Sharing it opens client review for the project.
 */
final class AddVersion
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Project $project, string $title, ?string $url, ?string $description, bool $shared): DeliverableVersion
    {
        $base = trim((string) preg_replace('/\s*·\s*v\d+\s*$/u', '', trim($title)));

        return DB::transaction(function () use ($organization, $actor, $project, $base, $url, $description, $shared): DeliverableVersion {
            $deliverable = Deliverable::query()
                ->where('organization_id', $organization->id)
                ->where('project_id', $project->id)
                ->whereRaw('lower(title) = ?', [mb_strtolower($base)])
                ->first() ?? Deliverable::create([
                    'organization_id' => $organization->id,
                    'project_id' => $project->id,
                    'output_id' => null,
                    'title' => $base,
                    'due_on' => ($project->ends ?? Carbon::today())->toDateString(),
                    'status' => 'draft',
                ]);

            Deliverable::query()->whereKey($deliverable->id)->lockForUpdate()->firstOrFail();
            $revision = ((int) DeliverableVersion::query()->where('deliverable_id', $deliverable->id)->max('revision')) + 1;
            $version = DeliverableVersion::create([
                'organization_id' => $organization->id,
                'deliverable_id' => $deliverable->id,
                'revision' => $revision,
                'file_id' => null,
                'url' => $url !== null && trim($url) !== '' ? trim($url) : null,
                'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
                'review_status' => 'pending',
                'published_by' => $actor->id,
                'published_at' => $shared ? now() : null,
            ]);

            $deliverable->forceFill(['status' => $shared ? 'in_review' : 'draft'])->save();
            if ($shared && ! $project->client_access) {
                $project->forceFill(['client_access' => true])->save();
            }

            $this->audit->record($organization, $actor, 'delivery.deliverable_version.added', 'deliverable_version', $version->id, [
                'deliverable_id' => $deliverable->id,
                'revision' => $revision,
                'shared' => $shared,
            ]);

            return $version;
        });
    }
}
