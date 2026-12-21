<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublication;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\PublicCopies;
use RuntimeException;

final class PublishMediaItem
{
    public function __construct(private readonly PublicCopies $copies) {}

    public function publish(User $actor, MediaItem $item): string
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);
        abort_unless($library->allowsPublicCopies(), 422, 'Only publishable spaces can release public copies.');
        abort_if($item->trashed_at !== null || $item->current_version_id === null, 404);

        $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
        abort_unless($version->asset !== null, 404);

        try {
            $written = $this->copies->publish($item);
        } catch (RuntimeException $error) {
            abort(422, $error->getMessage());
        }

        $rendition = MediaRendition::query()
            ->where('version_id', $version->id)
            ->where('preset', 'thumb_640')
            ->where('job_status', 'ready')
            ->first();
        $publicKey = $written['thumb_640'] ?? $written['original'];

        // Create/refresh MediaRight & MediaPublication only when sites & approval_requests exist for the org.
        $siteId = DB::table('sites')->where('organization_id', $item->organization_id)->orderBy('id')->value('id');
        if ($siteId !== null && $rendition !== null) {
            $right = MediaRight::query()->firstOrCreate(
                ['organization_id' => $item->organization_id, 'version_id' => $version->id],
                [
                    'rights_holder' => 'Workspace',
                    'license' => 'Owned — Perpetual',
                    'permitted_use' => 'Public website.',
                    'public_use' => true,
                    'starts' => now()->toDateString(),
                ],
            );

            $attachmentId = DB::table('media_attachments')
                ->where('organization_id', $item->organization_id)
                ->where('version_id', $version->id)
                ->orderBy('id')
                ->value('id');

            $approvalId = DB::table('approval_requests')
                ->where('organization_id', $item->organization_id)
                ->orderBy('id')
                ->value('id');

            if ($attachmentId !== null && $approvalId !== null) {
                MediaPublication::query()->updateOrCreate(
                    [
                        'organization_id' => $item->organization_id,
                        'site_id' => (int) $siteId,
                        'public_path' => $publicKey,
                    ],
                    [
                        'attachment_id' => (int) $attachmentId,
                        'version_id' => $version->id,
                        'rendition_id' => $rendition->id,
                        'rights_id' => $right->id,
                        'approval_id' => (int) $approvalId,
                        'published_by' => $library->owner_id,
                        'published_at' => now(),
                        'withdrawn_at' => null,
                    ],
                );
            }
        }

        MediaEvent::create([
            'organization_id' => $item->organization_id,
            'library_id' => $library->id,
            'item_id' => $item->id,
            'member_id' => $library->owner_id,
            'action' => 'publish',
            'outcome' => 'allowed',
            'request_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'context' => ['public_path' => $publicKey],
        ]);

        return Storage::disk(MediaStorage::PUBLIC_DISK)->url($written['original']);
    }

    public function withdraw(User $actor, MediaItem $item): void
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);

        $pubs = MediaPublication::query()
            ->where('organization_id', $item->organization_id)
            ->whereIn('version_id', MediaVersion::query()->where('item_id', $item->id)->select('id'))
            ->whereNull('withdrawn_at')
            ->get();

        foreach ($pubs as $pub) {
            $pub->forceFill(['withdrawn_at' => now()])->save();
        }
        $this->copies->withdraw($item);

        MediaEvent::create([
            'organization_id' => $item->organization_id,
            'library_id' => $library->id,
            'item_id' => $item->id,
            'member_id' => $library->owner_id,
            'action' => 'unpublish',
            'outcome' => 'allowed',
            'request_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'context' => ['withdrawn' => $pubs->count()],
        ]);
    }
}
