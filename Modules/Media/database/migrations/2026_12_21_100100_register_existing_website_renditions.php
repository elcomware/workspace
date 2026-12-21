<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        // Earlier releases published only a WebP thumbnail. Never copy the private original.
        $published = DB::table('media_publications as p')
            ->join('media_items as i', 'i.current_version_id', '=', 'p.version_id')
            ->join('media_libraries as l', 'l.id', '=', 'i.library_id')
            ->join('media_renditions as r', 'r.id', '=', 'p.rendition_id')
            ->whereColumn('p.organization_id', 'i.organization_id')
            ->whereColumn('r.version_id', 'p.version_id')
            ->where('l.code', 'website')
            ->where('r.preset', 'thumb_640')
            ->whereNull('p.withdrawn_at')
            ->whereNull('p.expires_at')
            ->whereNull('i.trashed_at')
            ->select(['p.organization_id', 'p.version_id', 'p.public_path', 'p.published_at', 'i.library_id', 'i.id as item_id', 'r.preset', 'r.width_px', 'r.height_px'])
            ->orderByDesc('p.id')->cursor();

        $disk = Storage::disk('public');
        foreach ($published as $row) {
            if (! preg_match('~^media/[0-9]+/website/[A-Za-z0-9_-]+/thumb_640\\.webp$~D', $row->public_path) || ! $disk->exists($row->public_path)) {
                continue;
            }
            $data = (array) $row;
            unset($data['published_at']);
            DB::table('media_public_copies')->insertOrIgnore($data + [
                'media_type' => 'image/webp', 'bytes' => $disk->size($row->public_path),
                'created_at' => $row->published_at, 'updated_at' => $row->published_at,
            ]);
        }
    }

    public function down(): void
    {
        // Public files predate this migration. Keep their records on rollback.
    }
};
