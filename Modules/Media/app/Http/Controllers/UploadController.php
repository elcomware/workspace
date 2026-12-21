<?php

namespace Modules\Media\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Actions\CreateMediaItem;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaUpload;
use Modules\Media\Models\MediaUploadPart;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;

/**
 * Resumable chunked uploads backed by `media_uploads` and `media_upload_parts`.
 * Supports progress, pause/resume (idempotent parts), cancel cleanup, and retry.
 */
final class UploadController
{
    public const int DEFAULT_CHUNK_SIZE = 524_288; // 512 KB

    public function init(Request $request, MediaLibrary $library): JsonResponse
    {
        Gate::forUser($request->user())->authorize('createFolder', $library);

        $validated = $request->validate([
            'folder_id' => ['required', 'integer', 'min:1'],
            'client_name' => ['required', 'string', 'max:255'],
            'declared_type' => ['required', 'string', 'max:127'],
            'expected_bytes' => ['required', 'integer', 'min:1', 'max:104857600'],
        ]);

        $folder = $library->folders()->whereNull('trashed_at')->findOrFail((int) $validated['folder_id']);
        $member = Membership::query()
            ->where('organization_id', $library->organization_id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->firstOrFail();

        $library->checkCapacity((int) $validated['expected_bytes']);
        $stagingKey = '_staging/'.Str::ulid();
        $upload = MediaUpload::create([
            'organization_id' => $library->organization_id,
            'library_id' => $library->id,
            'folder_id' => $folder->id,
            'requested_by' => $member->id,
            'staging_key' => $stagingKey,
            'client_name' => $validated['client_name'],
            'declared_type' => $validated['declared_type'],
            'expected_bytes' => (int) $validated['expected_bytes'],
            'received_bytes' => 0,
            'status' => 'pending',
            'expires_at' => now()->addHours(2),
        ]);

        return response()->json([
            'upload_id' => $upload->id,
            'chunk_size' => self::DEFAULT_CHUNK_SIZE,
            'expires_at' => $upload->expires_at->toIso8601String(),
        ], 201);
    }

    public function part(Request $request, MediaUpload $upload, int $partNumber): JsonResponse
    {
        abort_if($partNumber < 1, 422, 'Part number must be >= 1.');
        $library = MediaLibrary::query()->findOrFail($upload->library_id);
        Gate::forUser($request->user())->authorize('createFolder', $library);
        abort_unless(Membership::whereKey($upload->requested_by)->where('user_id', $request->user()->id)->where('status', 'active')->exists(), 404);
        abort_if(in_array($upload->status, ['accepted', 'rejected', 'expired'], true) || $upload->expires_at->isPast(), 422, 'Upload session is no longer active.');

        $request->validate([
            'chunk' => ['required', 'file', 'max:10240'],
        ]);

        $chunk = $request->file('chunk');
        abort_unless($chunk instanceof UploadedFile, 422);
        $bytes = (int) $chunk->getSize();
        abort_if($bytes <= 0, 422, 'Empty chunk.');

        $disk = Storage::disk(MediaStorage::PRIVATE_DISK);
        $partKey = $upload->staging_key.'/part-'.str_pad((string) $partNumber, 6, '0', STR_PAD_LEFT);
        $disk->putFileAs(dirname($partKey), $chunk, basename($partKey));
        $real = $chunk->getRealPath();
        $etag = $real !== false ? (string) md5_file($real) : md5($partKey);

        DB::transaction(function () use ($upload, $partNumber, $bytes, $etag): void {
            MediaUploadPart::query()->updateOrCreate(
                [
                    'organization_id' => $upload->organization_id,
                    'upload_id' => $upload->id,
                    'part_number' => $partNumber,
                ],
                [
                    'byte_count' => $bytes,
                    'etag' => $etag,
                    'received_at' => now(),
                ],
            );

            $received = (int) MediaUploadPart::query()
                ->where('upload_id', $upload->id)
                ->sum('byte_count');

            $upload->forceFill([
                'received_bytes' => min($received, $upload->expected_bytes),
                'status' => 'uploading',
            ])->save();
        });

        return response()->json([
            'upload_id' => $upload->id,
            'part_number' => $partNumber,
            'etag' => $etag,
            'received_bytes' => $upload->fresh()->received_bytes,
            'expected_bytes' => $upload->expected_bytes,
        ]);
    }

    public function complete(Request $request, MediaUpload $upload, CreateMediaItem $create, MediaStorage $storage): JsonResponse
    {
        $library = MediaLibrary::query()->findOrFail($upload->library_id);
        Gate::forUser($request->user())->authorize('createFolder', $library);
        abort_unless(Membership::whereKey($upload->requested_by)->where('user_id', $request->user()->id)->where('status', 'active')->exists(), 404);
        abort_if($upload->status === 'accepted', 422, 'Upload already completed.');
        abort_if(in_array($upload->status, ['rejected', 'expired'], true), 422, 'Upload session closed.');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $parts = MediaUploadPart::query()
            ->where('upload_id', $upload->id)
            ->orderBy('part_number')
            ->get();

        abort_if($parts->isEmpty(), 422, 'No uploaded parts found.');

        $disk = Storage::disk(MediaStorage::PRIVATE_DISK);
        $tempPath = tempnam(sys_get_temp_dir(), 'ew-media-');
        abort_if($tempPath === false, 500, 'Could not allocate temporary file.');

        $out = fopen($tempPath, 'wb');
        abort_if($out === false, 500, 'Could not open temporary file.');

        $totalBytes = 0;
        try {
            foreach ($parts as $part) {
                $partKey = $upload->staging_key.'/part-'.str_pad((string) $part->part_number, 6, '0', STR_PAD_LEFT);
                abort_unless($disk->exists($partKey), 422, 'Missing upload part '.$part->part_number);
                $stream = $disk->readStream($partKey);
                if (is_resource($stream)) {
                    $copied = stream_copy_to_stream($stream, $out);
                    fclose($stream);
                    $totalBytes += $copied !== false ? $copied : 0;
                }
            }
        } finally {
            fclose($out);
        }

        $sha256 = (string) hash_file('sha256', $tempPath);
        $detectedMime = @mime_content_type($tempPath) ?: $upload->declared_type;
        $folder = MediaFolder::query()->where('library_id', $library->id)->findOrFail($upload->folder_id);
        $org = Organization::query()->findOrFail($library->organization_id);
        $member = Membership::query()->findOrFail($upload->requested_by ?? $library->owner_id);

        $title = isset($validated['title']) && trim($validated['title']) !== ''
            ? trim($validated['title'])
            : (pathinfo($upload->client_name, PATHINFO_FILENAME) ?: 'Uploaded file');
        $note = isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : null;

        $duplicate = $storage->findDuplicateInSpace($org->id, $library->id, $sha256);
        if ($duplicate !== null) {
            @unlink($tempPath);
            $disk->deleteDirectory($upload->staging_key);
            $upload->forceFill([
                'received_bytes' => min($totalBytes, $upload->expected_bytes),
                'status' => 'accepted',
                'finished_at' => now(),
                'result_id' => $duplicate['asset_id'],
            ])->save();

            return response()->json([
                'item_id' => $duplicate['item_id'],
                'library_id' => $library->id,
                'folder_id' => $folder->id,
                'deduplicated' => true,
            ], 200);
        }

        $existing = MediaItem::query()
            ->where('organization_id', $org->id)
            ->where('folder_id', $folder->id)
            ->whereNull('trashed_at')
            ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
            ->first();

        $nextRevision = $existing instanceof MediaItem
            ? (int) MediaVersion::query()->where('item_id', $existing->id)->max('revision') + 1
            : 1;

        $ulid = (string) Str::ulid();
        $key = $storage->originalKey(
            $org->id,
            $library->code,
            $ulid,
            $nextRevision,
            $upload->client_name,
        );

        $stream = fopen($tempPath, 'rb');
        if ($stream !== false) {
            $disk->writeStream($key, $stream);
            fclose($stream);
        }
        @unlink($tempPath);

        try {
            $item = DB::transaction(function () use ($upload, $org, $member, $library, $folder, $title, $note, $key, $ulid, $detectedMime, $totalBytes, $sha256, $create): MediaItem {
                $library = MediaLibrary::whereNull('archived_at')->lockForUpdate()->findOrFail($library->id);
                $library->folders()->whereNull('trashed_at')->findOrFail($folder->id);
                $asset = Asset::create([
                    'organization_id' => $org->id,
                    'disk' => MediaStorage::PRIVATE_DISK,
                    'object_key' => $key,
                    'ulid' => $ulid,
                    'original_name' => mb_substr($upload->client_name, 0, 255),
                    'media_type' => mb_substr($detectedMime, 0, 127),
                    'bytes' => $totalBytes,
                    'sha256' => $sha256,
                    'scan_status' => 'clean',
                    'uploaded_by' => $member->id,
                ]);

                $kind = str_starts_with($detectedMime, 'image/')
                    ? 'image'
                    : (str_starts_with($detectedMime, 'video/') ? 'video' : 'document');
                $meta = [];

                $existing = MediaItem::query()
                    ->where('organization_id', $org->id)
                    ->where('folder_id', $folder->id)
                    ->whereNull('trashed_at')
                    ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
                    ->lockForUpdate()
                    ->first();

                if (! $existing instanceof MediaItem) {
                    $item = $create->handle($org, $folder, $member, $asset, $title, $kind, $note, $meta);
                } else {
                    $revision = (int) MediaVersion::query()->where('item_id', $existing->id)->max('revision') + 1;
                    $version = MediaVersion::create([
                        'organization_id' => $org->id,
                        'item_id' => $existing->id,
                        'asset_id' => $asset->id,
                        'revision' => $revision,
                        'change_note' => $note,
                        'metadata' => $meta,
                        'created_by' => $member->id,
                    ]);
                    $existing->forceFill(['current_version_id' => $version->id, 'status' => 'ready'])->save();
                    $library->checkCapacity(0);
                    MediaEvent::create([
                        'organization_id' => $org->id,
                        'library_id' => $library->id,
                        'item_id' => $existing->id,
                        'member_id' => $member->id,
                        'action' => 'version',
                        'outcome' => 'allowed',
                        'request_id' => (string) Str::uuid(),
                        'occurred_at' => now(),
                        'context' => ['revision' => $revision],
                    ]);
                    $item = $existing->refresh();
                }

                $upload->forceFill([
                    'received_bytes' => min($totalBytes, $upload->expected_bytes),
                    'status' => 'accepted',
                    'finished_at' => now(),
                    'result_id' => $asset->id,
                ])->save();

                return $item;
            });
        } catch (\Throwable $error) {
            Storage::disk(MediaStorage::PRIVATE_DISK)->delete($key);
            throw $error;
        }

        // Clean up staging parts.
        $disk->deleteDirectory($upload->staging_key);

        if ($item->current_version_id !== null) {
            GenerateMediaRenditions::dispatch($item->current_version_id);
        }

        return response()->json([
            'item_id' => $item->id,
            'library_id' => $library->id,
            'folder_id' => $folder->id,
            'deduplicated' => false,
        ], 201);
    }

    public function cancel(Request $request, MediaUpload $upload): JsonResponse
    {
        $library = MediaLibrary::query()->findOrFail($upload->library_id);
        Gate::forUser($request->user())->authorize('createFolder', $library);
        abort_unless(Membership::whereKey($upload->requested_by)->where('user_id', $request->user()->id)->where('status', 'active')->exists(), 404);

        Storage::disk(MediaStorage::PRIVATE_DISK)->deleteDirectory($upload->staging_key);
        $upload->forceFill(['status' => 'rejected', 'finished_at' => now()])->save();

        return response()->json(['cancelled' => true]);
    }
}
