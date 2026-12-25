<?php

namespace Modules\Media\Http\Controllers;

use App\Contracts\Media\PlayableMedia;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Media\Actions\CreateFolder;
use Modules\Media\Actions\MoveMediaItems;
use Modules\Media\Actions\ToggleMediaShare;
use Modules\Media\Actions\UploadMediaVersion;
use Modules\Media\Classes\FolderName;
use Modules\Media\Exceptions\DuplicateFolder;
use Modules\Media\Http\Requests\StoreFolderRequest;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaShare;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Queries\BrowseFolders;
use Modules\Media\Queries\DocumentLibrary;
use Modules\Media\Queries\OwnedLibraries;
use Modules\Media\Queries\QueryMediaUsage;
use Modules\Media\Services\ProjectPrivacy;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class LibraryController
{
    public function index(Request $request, OwnedLibraries $libraries, DocumentLibrary $documents): Response
    {
        return Inertia::render('media/index', [
            'libraries' => $libraries->forUser($request->user())->orderBy('title')->orderBy('id')->get(['id', 'title']),
            ...$documents->forUser($request->user()),
            'mediaTable' => $documents->tableForUser($request->user(), $request),
        ]);
    }

    public function show(Request $request, BrowseFolders $query, DocumentLibrary $documents, MediaLibrary $library, ?int $folder = null): Response
    {
        $page = $query->handle($request->user(), $library, $folder);
        $scoped = $documents->forUser($request->user(), [$library->id]);

        return Inertia::render('media/show', [
            ...$page,
            'documents' => $scoped['documents'],
            'folderOptions' => $scoped['folders'],
            'mediaTable' => $documents->tableForUser($request->user(), $request, [$library->id], $folder),
        ]);
    }

    public function upload(Request $request, UploadMediaVersion $action, MediaLibrary $library): RedirectResponse
    {
        Gate::authorize('createFolder', $library);
        $learningMime = $library->code === 'learning' && $library->visibility === 'private' ? ','.implode(',', array_keys(PlayableMedia::TYPES)) : '';
        $request->validate([
            'folder_id' => ['required', 'integer', 'min:1'], 'internal' => ['sometimes', 'boolean'],
            'title' => ['required', 'string', 'max:240'],
            'file' => ['required', 'file', 'max:51200', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp,image/svg+xml,text/plain,text/csv,application/zip,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.presentationml.presentation'.$learningMime],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $folder = $request->boolean('internal') ? ProjectPrivacy::internal($library) : $library->folders()->whereNull('trashed_at')->findOrFail($request->integer('folder_id'));
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $item = $action->handle(
            $request->user(),
            $library,
            $folder,
            $file,
            $request->string('title')->trim()->toString(),
            $request->filled('note') ? $request->string('note')->toString() : null,
        );

        // Upload deduplication can return a file in a different folder.
        if ($item->folder_id !== $folder->id && ProjectPrivacy::restricted($library, $folder)) {
            app(MoveMediaItems::class)->handle($request->user(), [$item->id], $folder);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Private document version added']);

        return back();
    }

    public function share(Request $request, ToggleMediaShare $action, MediaItem $item): RedirectResponse
    {
        $shared = $action->handle($request->user(), $item);
        Inertia::flash('toast', ['type' => 'success', 'message' => $shared ? 'Document shared in client preview' : 'Document set to private']);

        return back();
    }

    public function bulkShare(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'shared' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $targetShared = (bool) $validated['shared'];
        $items = MediaItem::query()
            ->whereIn('id', $validated['ids'])
            ->whereNull('trashed_at')
            ->get();

        $changed = 0;
        foreach ($items as $item) {
            $library = MediaLibrary::query()->find($item->library_id);
            if (! $library instanceof MediaLibrary || $item->current_version_id === null) {
                continue;
            }
            if (! Gate::forUser($user)->allows('createFolder', $library)) {
                continue;
            }

            $active = MediaShare::query()
                ->where('organization_id', $item->organization_id)
                ->where('version_id', $item->current_version_id)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->get();

            if ($targetShared && $active->isEmpty()) {
                ProjectPrivacy::ensureShareable($library, $item);
                $memberId = DB::table('memberships')
                    ->where('organization_id', $item->organization_id)
                    ->where('user_id', $user->id)
                    ->where('status', 'active')
                    ->value('id');
                if ($memberId !== null) {
                    MediaShare::create([
                        'organization_id' => $item->organization_id,
                        'version_id' => $item->current_version_id,
                        'issued_by' => (int) $memberId,
                        'token_hash' => hash('sha256', bin2hex(random_bytes(24))),
                        'expires_at' => now()->addDays(30),
                        'downloads' => 0,
                    ]);
                    $changed++;
                }
            } elseif (! $targetShared && $active->isNotEmpty()) {
                MediaShare::query()->whereIn('id', $active->pluck('id'))->update(['revoked_at' => now()]);
                $changed++;
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $targetShared ? "Shared {$changed} item(s)." : "Made {$changed} item(s) private."]);

        return back();
    }

    public function preview(Request $request, MediaItem $item): HttpResponse
    {
        return $this->serveItem($request, $item, false);
    }

    public function download(Request $request, MediaItem $item): HttpResponse
    {
        return $this->serveItem($request, $item, true);
    }

    public function destroy(Request $request, QueryMediaUsage $usage, MediaItem $item): RedirectResponse
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($request->user())->authorize('createFolder', $library);
        abort_if($item->trashed_at !== null, 404);

        $organization = Organization::query()->findOrFail($item->organization_id);
        $hasHold = DB::table('media_holds')
            ->where('organization_id', $organization->id)
            ->where('item_id', $item->id)
            ->whereNull('released_at')
            ->exists();
        if ($hasHold) {
            return back()->withErrors(['item' => 'This item has an active legal hold and cannot be trashed.']);
        }

        $memberId = DB::table('memberships')
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->value('id');

        $usages = $usage->forItem($organization, $item->id);
        $item->forceFill([
            'trashed_at' => now(),
            'trashed_by' => $memberId !== null ? (int) $memberId : null,
            'status' => 'trashed',
        ])->save();

        $note = $usages !== [] ? ' Note: it is still referenced in '.count($usages).' place(s).' : '';
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item moved to trash.'.$note]);

        return back();
    }

    private function serveItem(Request $request, MediaItem $item, bool $attachment): HttpResponse
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($request->user())->authorize('view', $library);
        abort_if($item->trashed_at !== null || $item->current_version_id === null, 404);

        $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
        $asset = $version->asset;
        abort_unless($asset !== null, 404);

        $diskName = $asset->disk === 'private' ? 'local' : $asset->disk;
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($asset->object_key), 404);

        $safeName = str_replace(['"', "\r", "\n"], '', $asset->original_name ?: 'file');
        $mime = $asset->media_type ?: 'application/octet-stream';

        // Never render uploaded SVGs inline to avoid script execution in app origin.
        $forceDownload = $attachment || $mime === 'image/svg+xml';

        return response()->file($disk->path($asset->object_key), [
            'Content-Type' => $mime,
            'Content-Disposition' => ($forceDownload ? 'attachment' : 'inline').'; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(StoreFolderRequest $request, CreateFolder $action, MediaLibrary $library): RedirectResponse
    {
        $parent = $request->filled('parent_id') ? $request->integer('parent_id') : null;
        try {
            $folder = $action->handle($request->user(), $library, new FolderName($request->string('name')->toString()), $parent);
        } catch (InvalidArgumentException|DuplicateFolder $error) {
            throw ValidationException::withMessages(['name' => $error->getMessage()]);
        }

        return to_route('media.show', ['library' => $library, 'folder' => $folder->id]);
    }
}
