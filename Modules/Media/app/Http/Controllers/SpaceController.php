<?php

namespace Modules\Media\Http\Controllers;

use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\MediaStorage;

final class SpaceController
{
    public function options(Request $request): JsonResponse
    {
        $orgs = DB::table('memberships as m')->join('organizations as o', 'o.id', '=', 'm.organization_id')->where('m.status', 'active')->where('m.user_id', $request->user()->id)->get(['o.id', 'o.name', 'm.id as member_id']);

        return response()->json($orgs->map(function ($org) {
            $org->people = DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.organization_id', $org->id)->where('m.status', 'active')->orderBy('u.name')->get(['m.id', 'u.name']);

            return $org;
        }));
    }

    public function settings(MediaLibrary $library, MediaStorage $storage): JsonResponse
    {
        Gate::authorize('view', $library);
        $folders = $library->folders()->whereNull('trashed_at')->orderBy('name')->get(['id', 'name', 'path', 'parent_id']);
        $names = $folders->pluck('name', 'id');

        return response()->json([
            'folders' => $folders->map(fn ($folder) => ['id' => $folder->id, 'path' => $folder->path, 'name' => collect(explode('/', trim($folder->path, '/')))->map(fn ($id) => $names[$id] ?? $folder->name)->implode(' / ')]),
            'members' => DB::table('media_space_members as sm')->join('memberships as m', 'm.id', '=', 'sm.member_id')->join('users as u', 'u.id', '=', 'm.user_id')->where('sm.library_id', $library->id)->where('m.status', 'active')->get(['sm.member_id as id', 'sm.role', 'u.name']),
            'disk' => MediaStorage::PRIVATE_DISK,
            'prefix' => Str::before($storage->originalKey($library->organization_id, $library->code, 'item', 1, 'file', 'YYYY', 'MM'), 'YYYY/'),
        ]);
    }

    public function save(Request $request, ?MediaLibrary $library = null): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => 'required|integer', 'title' => 'required|string|max:160', 'icon' => 'required|in:project,people,document,board,chart,message',
            'visibility' => 'required|in:organisation,private,public-capable', 'quota' => 'required|integer|min:1|max:1048576',
            'members' => 'array|max:1000', 'members.*.id' => 'required|integer|distinct', 'members.*.role' => 'required|in:manager,viewer,contributor',
        ]);
        DB::transaction(function () use ($request, $library, $data) {
            $org = (int) $data['organization_id'];
            $actor = Membership::where('organization_id', $org)->where('user_id', $request->user()->id)->where('status', 'active')->firstOrFail();
            DB::table('organizations')->where('id', $org)->lockForUpdate()->firstOrFail();
            if ($library) {
                $library = MediaLibrary::query()->where('organization_id', $org)->lockForUpdate()->findOrFail($library->id);
                Gate::authorize('manage', $library);
                if ($data['visibility'] !== 'public-capable') {
                    $this->requireUnpublished($library);
                }
            } else {
                $library = new MediaLibrary;
                $library->forceFill(['organization_id' => $org, 'owner_id' => $actor->id, 'module' => 'team', 'code' => 'team-'.Str::lower((string) Str::ulid()), 'default_retention_days' => 1825]);
            }
            if (MediaLibrary::where('organization_id', $org)->whereNull('archived_at')->whereRaw('lower(title) = ?', [mb_strtolower($data['title'])])->when($library->exists, fn ($q) => $q->where('id', '!=', $library->id))->exists()) {
                throw ValidationException::withMessages(['title' => 'A space with that name already exists.']);
            }
            /** @var list<array{id:int,role:string}> $members */
            $members = $data['members'] ?? [];
            $roles = collect($members)->pluck('role', 'id')->put($library->owner_id, 'manager');
            if (Membership::where('organization_id', $org)->where('status', 'active')->whereIn('id', $roles->keys())->count() !== $roles->count()) {
                throw ValidationException::withMessages(['members' => 'Choose active members of this organisation.']);
            }
            $library->forceFill(['title' => $data['title'], 'team_icon' => $data['icon'], 'classification' => $data['visibility'] === 'public-capable' ? 'publishable' : 'internal', 'visibility' => $data['visibility'], 'quota_bytes' => $data['quota'] * 1048576]);
            if ($library->exists) {
                $library->checkCapacity(0);
            }
            $library->save();
            DB::table('media_space_members')->where('library_id', $library->id)->delete();
            foreach ($roles as $id => $role) {
                DB::table('media_space_members')->insert(['organization_id' => $org, 'library_id' => $library->id, 'member_id' => $id, 'role' => $role]);
            }
        });

        return back();
    }

    private function requireUnpublished(MediaLibrary $library): void
    {
        if (DB::table('media_public_copies as p')->join('media_versions as v', 'v.id', '=', 'p.version_id')->join('media_items as i', 'i.id', '=', 'v.item_id')->where('i.library_id', $library->id)->exists()) {
            throw ValidationException::withMessages(['visibility' => 'Withdraw the public copies first.']);
        }
    }

    public function archive(MediaLibrary $library): RedirectResponse
    {
        Gate::authorize('manage', $library);
        $this->requireUnpublished($library);
        $library->forceFill(['archived_at' => now()])->save();

        return back();
    }
}
