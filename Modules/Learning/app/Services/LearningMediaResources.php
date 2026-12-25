<?php

namespace Modules\Learning\Services;

use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Media\PlayableMedia;
use App\Models\Membership;
use Illuminate\Validation\ValidationException;

final readonly class LearningMediaResources
{
    public function __construct(private MediaSelections $media, private MediaAssets $assets, private MediaSpaces $spaces, private LearningCaptionTracks $captions) {}

    /** @param list<array<string,mixed>> $rows
     * @param  list<array<string,mixed>>  $previous
     * @return list<array<string,mixed>>
     */
    public function resolve(Membership $actor, array $rows, array $previous): array
    {
        if ($rows !== [] && ! LearningMediaSpace::isPrivate($this->spaces->findForOrganization($actor->organization_id, 'learning'))) {
            $this->invalid();
        }
        $old = [];
        foreach ($previous as $row) {
            $old[$row['item_id'].':'.$row['version_id']] = $row;
        }
        $result = [];
        $seen = [];
        foreach ($rows as $row) {
            $item = (int) $row['item_id'];
            if (isset($seen[$item])) {
                $this->invalid();
            }
            $seen[$item] = true;
            $choice = $this->media->resolve($actor, 'learning', $item, false);
            if ($choice['public_url'] !== null) {
                $this->invalid();
            }
            if (isset($row['version_id'])) {
                $pin = $old[$item.':'.(int) $row['version_id']] ?? null;
                if ($pin === null || $pin['version_id'] !== (int) $row['version_id'] || (isset($row['asset_id']) && $pin['asset_id'] !== (int) $row['asset_id'])) {
                    $this->invalid();
                }
                $versionId = $pin['version_id'];
                $assetId = $pin['asset_id'];
            } else {
                if (isset($row['asset_id'])) {
                    $this->invalid();
                }
                $versionId = $choice['version_id'];
                $assetId = $choice['asset_id'];
            }
            $resource = ['item_id' => $item, 'version_id' => $versionId, 'asset_id' => $assetId, 'title' => trim($row['title'])];
            foreach (['caption', 'transcript'] as $field) {
                if (isset($row[$field])) {
                    $resource[$field] = $row[$field];
                }
            }
            if (isset($row['captions'])) {
                $resource['captions'] = $this->captions->validate($row['captions']);
            }
            $result[] = $resource;
        }
        $this->checkAssets($actor->organization_id, $result);

        return $result;
    }

    /** @param array<string,mixed> $row
     * @param  array<string,mixed>|null  $previous
     * @param  array<string,mixed>|null  $source
     * @return array<string,mixed>
     */
    public function resolveCover(Membership $actor, array $row, ?array $previous, ?array $source = null): array
    {
        $resolved = $this->resolve($actor, [$row], array_values(array_filter([$source, $previous])))[0];
        $asset = $this->assets->find($actor->organization_id, [$resolved['asset_id']])[$resolved['asset_id']] ?? null;
        if (! CourseCovers::valid($asset)) {
            $this->invalid();
        }

        return $resolved;
    }

    /** @param list<array<string,mixed>> $rows */
    public function checkAssets(int $organizationId, array $rows): void
    {
        $assets = $this->assets->find($organizationId, array_column($rows, 'asset_id'));
        foreach ($rows as $row) {
            $asset = $assets[$row['asset_id']] ?? null;
            if ($asset === null || $asset->scanStatus !== 'clean' || $asset->publicUrl !== null) {
                $this->invalid();
            }
            if (! empty($row['captions']) && PlayableMedia::kind($asset->mediaType) !== 'video') {
                throw ValidationException::withMessages(['content.native_resources' => __('Timed captions require a private video.')]);
            }
        }
    }

    /** @param list<array<string,mixed>> $rows */
    public function attach(Membership $actor, string $type, int $id, array $rows): void
    {
        $versions = [];
        foreach ($rows as $row) {
            $versions['v'.$row['version_id']] = $row['version_id'];
        }
        $this->media->sync($actor, $type, $id, 'learning', $versions);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['content.native_resources' => __('Select an available private learning file.')]);
    }
}
