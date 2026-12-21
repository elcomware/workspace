<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

final class SavePageVersion
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param array{
     *   title: string,
     *   description?: string|null,
     *   status?: string,
     *   block_kind?: string,
     *   block_heading?: string|null,
     *   block_text?: string|null,
     *   block_layout?: string|null,
     *   media_id?: int|null
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, PageRoute $route, array $data): PageVersion
    {
        if ($route->organization_id !== $organization->id) {
            abort(404);
        }

        $mediaId = $data['media_id'] ?? null;
        if ($mediaId !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $mediaId)) {
            throw ValidationException::withMessages(['media_id' => 'Media asset must belong to this organisation.']);
        }

        $status = $data['status'] ?? 'draft';
        if (! in_array($status, ['draft', 'review', 'scheduled'], true)) {
            $status = 'draft';
        }

        return DB::transaction(function () use ($organization, $actor, $route, $data, $mediaId, $status): PageVersion {
            $lockedRoute = PageRoute::query()->lockForUpdate()->findOrFail($route->id);
            $maxRevision = (int) PageVersion::query()
                ->where('organization_id', $organization->id)
                ->where('route_id', $lockedRoute->id)
                ->max('revision');

            $version = PageVersion::create([
                'organization_id' => $organization->id,
                'route_id' => $lockedRoute->id,
                'revision' => $maxRevision + 1,
                'title' => trim($data['title']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
                'status' => $status,
                'published_at' => null,
                'author_id' => $actor->id,
                'review_id' => null,
            ]);

            ContentBlock::create([
                'organization_id' => $organization->id,
                'version_id' => $version->id,
                'position' => 0,
                'kind' => $data['block_kind'] ?? 'hero',
                'settings' => [
                    'layout' => $data['block_layout'] ?? 'split',
                    'reducedMotionPoster' => true,
                ],
                'body' => [
                    'heading' => trim($data['block_heading'] ?? $data['title']),
                    'text' => trim($data['block_text'] ?? ''),
                ],
                'media_id' => $mediaId,
            ]);

            $this->audit->record($organization, $actor, 'page_version.created', 'page_version', $version->id, [
                'route_id' => $lockedRoute->id,
                'revision' => $version->revision,
                'status' => $status,
            ]);

            return $version->load('blocks');
        });
    }
}
