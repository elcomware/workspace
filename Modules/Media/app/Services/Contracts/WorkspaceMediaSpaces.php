<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Media\MediaSpaceSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;

final class WorkspaceMediaSpaces implements MediaSpaces
{
    public function ensureSpace(int $organizationId, int $ownerMemberId, MediaSpaceDefinition $definition, bool $requireNew = false): int
    {
        return DB::transaction(function () use ($organizationId, $ownerMemberId, $definition, $requireNew): int {
            $library = MediaLibrary::query()
                ->where('organization_id', $organizationId)
                ->where('code', $definition->key)
                ->first();

            if ($requireNew && $library instanceof MediaLibrary) {
                throw ValidationException::withMessages(['code' => __('This project reference would reuse another project media space. Choose a different reference pattern.')]);
            }

            $visibility = $definition->publicCapable ? 'public-capable' : 'private';

            if (! $library instanceof MediaLibrary) {
                $library = new MediaLibrary;
                $library->forceFill([
                    'organization_id' => $organizationId,
                    'code' => $definition->key,
                    'title' => $definition->title,
                    'classification' => $definition->classification,
                    'owner_id' => $ownerMemberId,
                    'default_retention_days' => $definition->retentionDays,
                    'quota_bytes' => $definition->quotaBytes,
                    'module' => $definition->module,
                    'visibility' => $visibility,
                    'restricted_root' => $definition->restrictedRoot,
                    'folder_template' => $definition->defaultFolders,
                    'scope_type' => $definition->scopeType,
                    'scope_id' => $definition->scopeId,
                ])->save();
            } else {
                $library->forceFill([
                    'title' => $library->title !== '' ? $library->title : $definition->title,
                    'module' => $library->module ?? $definition->module,
                    'visibility' => $definition->publicCapable ? 'public-capable' : ($library->visibility ?? 'private'),
                    'restricted_root' => $definition->restrictedRoot,
                    'default_retention_days' => $library->default_retention_days ?? $definition->retentionDays,
                    'quota_bytes' => $library->quota_bytes ?? $definition->quotaBytes,
                    'folder_template' => $definition->defaultFolders,
                    'scope_type' => $library->scope_type ?? $definition->scopeType,
                    'scope_id' => $library->scope_id ?? $definition->scopeId,
                ])->save();
            }

            $existingNames = MediaFolder::query()
                ->where('organization_id', $organizationId)
                ->where('library_id', $library->id)
                ->whereNull('parent_id')
                ->whereNull('trashed_at')
                ->get(['id', 'name'])
                ->mapWithKeys(static fn (MediaFolder $f): array => [mb_strtolower($f->name) => $f->id])
                ->all();

            $position = (int) (MediaFolder::query()
                ->where('organization_id', $organizationId)
                ->where('library_id', $library->id)
                ->whereNull('parent_id')
                ->max('position') ?? -1) + 1;

            foreach ($definition->defaultFolders as $folderName) {
                $clean = trim($folderName);
                if ($clean === '' || isset($existingNames[mb_strtolower($clean)])) {
                    continue;
                }
                $folder = new MediaFolder;
                $folder->forceFill([
                    'organization_id' => $organizationId,
                    'library_id' => $library->id,
                    'parent_id' => null,
                    'name' => $clean,
                    'position' => $position++,
                    'inherit_access' => ! $definition->restrictedRoot,
                    'created_by' => $ownerMemberId,
                    'path' => '/',
                    'depth' => 0,
                ])->save();
                $folder->forceFill(['path' => '/'.$folder->id.'/'])->save();
                $existingNames[mb_strtolower($clean)] = $folder->id;
            }

            return $library->id;
        });
    }

    public function syncOrganizationSpaces(int $organizationId, int $ownerMemberId): array
    {
        /** @var iterable<MediaSpaceProvider> $providers */
        $providers = app()->tagged('media.space_providers');

        $seen = [];
        foreach ($providers as $provider) {
            foreach ($provider->spacesFor($organizationId) as $def) {
                // First provider declaring a key wins (so owning modules override CoreMediaSpaces).
                if (isset($seen[$def->key])) {
                    continue;
                }
                $seen[$def->key] = true;
                $this->ensureSpace($organizationId, $ownerMemberId, $def);
            }
        }

        return $this->listForOrganization($organizationId);
    }

    public function listForOrganization(int $organizationId): array
    {
        $rows = MediaLibrary::query()->whereNull('archived_at')
            ->where('organization_id', $organizationId)
            ->orderByRaw("case code when 'website' then 0 when 'brand' then 1 when 'shared' then 2 when 'people' then 8 when 'finance' then 9 else 5 end")
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        return array_values($rows->map(fn (MediaLibrary $row): MediaSpaceSummary => $this->summary($row))->all());
    }

    public function findForOrganization(int $organizationId, string $key): ?MediaSpaceSummary
    {
        $row = MediaLibrary::query()->where('organization_id', $organizationId)->where('code', $key)->whereNull('archived_at')->first();

        return $row === null ? null : $this->summary($row);
    }

    private function summary(MediaLibrary $row): MediaSpaceSummary
    {
        return new MediaSpaceSummary(
            id: $row->id,
            key: $row->code,
            title: $row->title,
            module: (string) ($row->module ?? 'core'),
            classification: $row->classification,
            visibility: (string) ($row->visibility ?? ($row->classification === 'publishable' ? 'public-capable' : 'private')),
            restrictedRoot: (bool) ($row->restricted_root ?? false),
            retentionDays: (int) ($row->default_retention_days ?? 1825),
            quotaBytes: (int) ($row->quota_bytes ?? 5_368_709_120),
            scopeType: $row->scope_type,
            scopeId: $row->scope_id,
        );
    }

    public function documentSpace(int $organizationId, ?int $projectId): string
    {
        if (! $projectId) {
            return 'shared';
        }

        return (string) (MediaLibrary::where('organization_id', $organizationId)->where('scope_type', 'project')->where('scope_id', $projectId)->whereNull('archived_at')->value('code') ?? 'project-unavailable');
    }
}
