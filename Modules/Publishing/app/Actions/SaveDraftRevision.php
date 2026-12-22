<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;

/**
 * Saves a full draft revision of one route: title, description and the whole
 * ordered block list. When the newest revision is still an unpublished draft
 * it is rewritten in place (an editor saving twice does not pile up
 * revisions); otherwise a new revision is appended so published history
 * stays intact. Publishing is a separate step (PublishPageVersion).
 *
 * Shared by the CMS editor and the page builder.
 */
final class SaveDraftRevision
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  list<array{kind: string, settings?: array<string, mixed>, body?: array<string, mixed>}>|null  $blocks  null keeps the blocks of the newest revision
     * @param  array<string, mixed>|null  $fields  CMS fields (body, image, icon…); null keeps those of the newest revision
     */
    public function handle(
        Organization $organization,
        Membership $actor,
        PageRoute $route,
        string $title,
        ?string $description,
        ?array $blocks,
        ?array $fields = null,
        bool $preserveDescription = false,
    ): PageVersion {
        abort_unless($route->organization_id === $organization->id, 404);

        return DB::transaction(function () use ($organization, $actor, $route, $title, $description, $blocks, $fields, $preserveDescription): PageVersion {
            PageRoute::query()->lockForUpdate()->findOrFail($route->id);

            /** @var PageVersion|null $latest */
            $latest = PageVersion::query()
                ->where('organization_id', $organization->id)
                ->where('route_id', $route->id)
                ->with('blocks')
                ->orderByDesc('revision')
                ->first();

            if ($blocks === null) {
                $blocks = $latest === null ? [] : $latest->blocks->map(fn (ContentBlock $block): array => [
                    'kind' => $block->kind,
                    'settings' => (array) $block->settings,
                    'body' => (array) $block->body,
                    'media_id' => $block->media_id,
                ])->values()->all();
            }

            $description = $preserveDescription ? $latest?->description : $description;
            $description = $description !== null && trim($description) !== '' ? trim($description) : null;
            $fields ??= $latest?->fields;
            $media = app(MediaSelections::class);
            $refs = [];
            foreach (['cover', 'og'] as $slot) {
                if (! empty($fields[$slot]['id'])) {
                    $fields[$slot] = $media->resolve($actor, 'website', (int) $fields[$slot]['id']);
                    $refs[$slot] = $fields[$slot]['version_id'];
                }
            }
            foreach ($blocks as $position => $block) {
                foreach ($block['settings']['media'] ?? [] as $index => $pick) {
                    $file = $media->resolve($actor, 'website', (int) $pick['id']);
                    $blocks[$position]['settings']['media'][$index] = $file;
                    $refs['block-'.($position + 1).'-'.($index + 1)] = $file['version_id'];
                }
            }

            if ($latest !== null && $latest->status === 'draft') {
                $version = $latest;
                $version->update([
                    'title' => trim($title),
                    'description' => $description,
                    'author_id' => $actor->id,
                    'fields' => $fields,
                ]);
                ContentBlock::query()->where('organization_id', $organization->id)->where('version_id', $version->id)->delete();
            } else {
                $version = PageVersion::create([
                    'organization_id' => $organization->id,
                    'route_id' => $route->id,
                    'revision' => ($latest->revision ?? 0) + 1,
                    'title' => trim($title),
                    'description' => $description,
                    'status' => 'draft',
                    'published_at' => null,
                    'author_id' => $actor->id,
                    'review_id' => null,
                    'fields' => $fields,
                ]);
            }

            foreach (array_values($blocks) as $position => $block) {
                ContentBlock::create([
                    'organization_id' => $organization->id,
                    'version_id' => $version->id,
                    'position' => $position,
                    'kind' => $block['kind'],
                    'settings' => $block['settings'] ?? [],
                    'body' => $block['body'] ?? [],
                    'media_id' => $block['media_id'] ?? null,
                ]);
            }

            $media->sync($actor, 'page_version', $version->id, 'website', $refs);
            $this->audit->record($organization, $actor, 'page_version.saved', 'page_version', $version->id, [
                'route_id' => $route->id,
                'revision' => $version->revision,
            ]);

            return $version->load('blocks');
        });
    }
}
