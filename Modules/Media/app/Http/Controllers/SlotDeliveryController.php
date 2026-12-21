<?php

namespace Modules\Media\Http\Controllers;

use App\Support\PublicSiteSlots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Services\MediaStorage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stable public address of a slot ("/media/slot/site.download.letterhead.en"):
 * serves the published copy with its real file name, so editors can link a
 * slot from page content without knowing where the file is stored.
 */
final class SlotDeliveryController
{
    public function __invoke(Request $request, string $key): Response
    {
        $orgId = (int) DB::table('organizations')
            ->where('slug', config('app.public_site_organization', 'elcomware-studio'))->value('id');
        abort_if($orgId === 0, 404);

        $row = DB::table('media_slot_assignments as sa')
            ->join('media_items as i', 'i.id', '=', 'sa.item_id')
            ->join('media_public_copies as pc', function ($join): void {
                $join->on('pc.version_id', '=', 'i.current_version_id')->where('pc.preset', '=', 'original');
            })
            ->join('media_versions as v', 'v.id', '=', 'i.current_version_id')
            ->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->where('sa.organization_id', $orgId)
            ->where('sa.slot_key', $key)
            ->whereNull('i.trashed_at')
            ->first(['pc.public_path', 'pc.media_type', 'a.original_name']);

        if ($row === null) {
            // Unassigned slots with a static fallback (the logos) still answer.
            $slot = PublicSiteSlots::all()[$key] ?? null;
            abort_if($slot === null, 404);

            return redirect($slot->url);
        }

        $disk = Storage::disk(MediaStorage::PUBLIC_DISK);
        abort_unless($disk->exists($row->public_path), 404);
        $inline = str_starts_with((string) $row->media_type, 'image/') || str_starts_with((string) $row->media_type, 'video/');

        return $disk->response($row->public_path, (string) $row->original_name, [
            'Content-Type' => (string) $row->media_type,
            'Cache-Control' => 'public, max-age=300',
        ], $inline ? 'inline' : 'attachment');
    }
}
