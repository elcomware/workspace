<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\ProjectBrandImages;
use App\Models\Membership;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Queries\OwnedLibraries;
use Modules\Media\Services\MediaStorage;
use Symfony\Component\HttpFoundation\Response;

final class ProjectBrandImageDirectory implements ProjectBrandImages
{
    public function __construct(private readonly OwnedLibraries $libraries) {}

    public function choices(Membership $actor, int $projectId, string $slot): array
    {
        $choices = [];
        $rows = $this->query($actor->organization_id, $projectId, $slot, $actor)
            ->whereColumn('i.current_version_id', 'v.id')->orderByDesc('v.id')->limit(50)
            ->get(['v.id', 'i.title']);
        foreach ($rows as $row) {
            $choices[] = ['versionId' => (int) $row->id, 'title' => (string) $row->title];
        }

        return $choices;
    }

    public function selectable(Membership $actor, int $projectId, string $slot, int $versionId): bool
    {
        $key = $this->query($actor->organization_id, $projectId, $slot, $actor)
            ->whereColumn('i.current_version_id', 'v.id')->where('v.id', $versionId)->value('rendition.object_key');

        return is_string($key) && Storage::disk(MediaStorage::PRIVATE_DISK)->exists($key);
    }

    public function available(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): bool
    {
        return $this->key($organizationId, $projectId, $slot, $versionId, $staff) !== null;
    }

    public function response(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff = null): ?Response
    {
        $key = $this->key($organizationId, $projectId, $slot, $versionId, $staff);
        if ($key === null) {
            return null;
        }

        return Storage::disk(MediaStorage::PRIVATE_DISK)->response($key, $slot.'.webp', [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function key(int $organizationId, int $projectId, string $slot, int $versionId, ?Membership $staff): ?string
    {
        $key = $this->query($organizationId, $projectId, $slot, $staff)->where('v.id', $versionId)->value('rendition.object_key');

        return is_string($key) && Storage::disk(MediaStorage::PRIVATE_DISK)->exists($key) ? $key : null;
    }

    private function query(int $organizationId, int $projectId, string $slot, ?Membership $staff): Builder
    {
        $preset = match ($slot) {
            'logo' => 'thumb_320',
            'cover' => 'thumb_640',
            default => throw new \InvalidArgumentException('Invalid project branding slot.'),
        };
        $query = DB::table('media_versions as v')
            ->join('media_items as i', fn ($join) => $join->on('i.id', '=', 'v.item_id')->on('i.organization_id', '=', 'v.organization_id'))
            ->join('media_libraries as l', fn ($join) => $join->on('l.id', '=', 'i.library_id')->on('l.organization_id', '=', 'i.organization_id'))
            ->join('media_folders as f', fn ($join) => $join->on('f.id', '=', 'i.folder_id')->on('f.library_id', '=', 'l.id')->on('f.organization_id', '=', 'l.organization_id'))
            ->join('assets as original', fn ($join) => $join->on('original.id', '=', 'v.asset_id')->on('original.organization_id', '=', 'v.organization_id'))
            ->join('media_renditions as r', fn ($join) => $join->on('r.version_id', '=', 'v.id')->on('r.organization_id', '=', 'v.organization_id'))
            ->join('assets as rendition', fn ($join) => $join->on('rendition.id', '=', 'r.asset_id')->on('rendition.organization_id', '=', 'r.organization_id'))
            ->where('v.organization_id', $organizationId)->where('l.scope_type', 'project')->where('l.scope_id', $projectId)
            ->where('l.classification', 'client')->where('l.visibility', 'private')->whereNull('l.archived_at')
            ->whereNull('i.trashed_at')->where('i.kind', 'image')
            ->whereNull('f.parent_id')->whereNull('f.trashed_at')->whereRaw('lower(f.name) = ?', ['branding'])
            ->whereIn('original.media_type', ['image/png', 'image/jpeg', 'image/webp', 'image/gif'])->where('original.scan_status', 'clean')
            ->where('r.preset', $preset)->where('r.job_status', 'ready')->where('rendition.media_type', 'image/webp')
            ->where('rendition.scan_status', 'clean')->where('rendition.disk', MediaStorage::PRIVATE_DISK);

        if ($staff !== null) {
            if ($staff->organization_id !== $organizationId || $staff->status !== 'active' || ! $staff->user->hasVerifiedEmail()) {
                return $query->whereRaw('1 = 0');
            }

            // Match the canonical MediaLibraryPolicy view predicate. Do not let a
            // Portal role grant access to an otherwise non-visible Media library.
            $query->whereIn('l.id', $this->libraries->forUser($staff->user)->select('media_libraries.id')->toBase());
        }

        return $query;
    }
}
