<?php

namespace Modules\Media\Database\Seeders;

use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Actions\CreateMediaItem;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaCollection;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublication;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaTag;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\BrandWebsiteLibrary;
use Modules\Media\Services\MediaStorage;

/**
 * Idempotent realistic demo media library for "elcomware-studio":
 * - Syncs all Spaces via MediaSpaces contract (Website & CMS, Brand, Shared,
 *   Personnel, Finance, and one space per seeded project).
 * - Files the official brand kit and the website assets (BrandWebsiteLibrary), publishes
 *   them as public copies and assigns the default slots.
 * - Seeds realistic files in every project space, Shared, Personnel, and Finance.
 * - Migrates any legacy keys into canonical `{org}/{space}/{yyyy}/{mm}/{ulid}/v{n}/{name}` paths.
 */
class MediaDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $org instanceof Organization) {
            return;
        }

        $owner = Membership::query()->where('organization_id', $org->id)->orderBy('id')->firstOrFail();
        $spaces = app(MediaSpaces::class);
        $storage = app(MediaStorage::class);
        $create = app(CreateMediaItem::class);

        $spaces->syncOrganizationSpaces($org->id, $owner->id);

        $libraries = MediaLibrary::query()
            ->where('organization_id', $org->id)
            ->get()
            ->keyBy('code');

        $privateDisk = Storage::disk(MediaStorage::PRIVATE_DISK);
        $publicDisk = Storage::disk(MediaStorage::PUBLIC_DISK);
        $launchTag = MediaTag::query()->firstOrCreate(['organization_id' => $org->id, 'label' => 'launch-2026']);
        $webTag = MediaTag::query()->firstOrCreate(['organization_id' => $org->id, 'label' => 'website']);
        $brandTag = MediaTag::query()->firstOrCreate(['organization_id' => $org->id, 'label' => 'brand']);

        $collection = MediaCollection::query()->firstOrCreate(
            ['organization_id' => $org->id, 'title' => 'Website Launch Kit'],
            ['owner_id' => $owner->id, 'description' => 'Approved hero visuals for public pages.'],
        );

        $folderFor = static function (MediaLibrary $library, string $name) use ($org, $owner): MediaFolder {
            $existing = MediaFolder::query()
                ->where('organization_id', $org->id)
                ->where('library_id', $library->id)
                ->whereNull('parent_id')
                ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                ->first();
            if ($existing instanceof MediaFolder) {
                return $existing;
            }
            $folder = new MediaFolder;
            $folder->forceFill([
                'organization_id' => $org->id,
                'library_id' => $library->id,
                'parent_id' => null,
                'name' => $name,
                'position' => 0,
                'inherit_access' => ! (bool) ($library->restricted_root ?? false),
                'created_by' => $owner->id,
                'path' => '/',
                'depth' => 0,
            ])->save();
            $folder->forceFill(['path' => '/'.$folder->id.'/'])->save();

            return $folder;
        };

        $siteId = DB::table('sites')->where('organization_id', $org->id)->orderBy('id')->value('id');
        $approvalId = DB::table('approval_requests')->where('organization_id', $org->id)->orderBy('id')->value('id');

        $seedItem = function (
            MediaLibrary $library,
            MediaFolder $folder,
            string $title,
            string $filename,
            string $mime,
            string $kind,
            string $bytes,
            string $note,
            array $tags = [],
            bool $publish = false,
            int $collectionPosition = 0,
        ) use ($org, $owner, $storage, $create, $privateDisk, $publicDisk, $collection, $siteId, $approvalId): MediaItem {
            $existing = MediaItem::query()
                ->where('organization_id', $org->id)
                ->where('library_id', $library->id)
                ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
                ->first();

            if ($existing instanceof MediaItem) {
                $version = MediaVersion::query()->with('asset')->find($existing->current_version_id);
                if ($version?->asset !== null) {
                    $asset = $version->asset;
                    $ulid = is_string($asset->ulid) && $asset->ulid !== '' ? $asset->ulid : (string) Str::ulid();
                    $currentDisk = $storage->normalizeDisk($asset->disk);
                    // Migrate legacy non-canonical or missing file into canonical layout without data loss.
                    if ($asset->disk === 'private' || ! Storage::disk($currentDisk)->exists($asset->object_key)) {
                        $canonical = $storage->originalKey($org->id, $library->code, $ulid, $version->revision, $filename);
                        $privateDisk->put($canonical, $bytes);
                        $asset->forceFill([
                            'disk' => MediaStorage::PRIVATE_DISK,
                            'object_key' => $canonical,
                            'ulid' => $ulid,
                            'original_name' => $filename,
                            'media_type' => $mime,
                            'bytes' => strlen($bytes),
                            'sha256' => hash('sha256', $bytes),
                            'scan_status' => 'clean',
                        ])->save();
                    }
                    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                        GenerateMediaRenditions::dispatchSync($version->id);
                    }
                }
                $item = $existing;
            } else {
                $sha256 = hash('sha256', $bytes);
                $duplicate = $storage->findDuplicateInSpace($org->id, $library->id, $sha256);
                if ($duplicate !== null) {
                    $existingItem = MediaItem::query()->find($duplicate['item_id']);
                    if ($existingItem instanceof MediaItem) {
                        return $existingItem;
                    }
                }
                $ulid = (string) Str::ulid();
                $key = $storage->originalKey($org->id, $library->code, $ulid, 1, $filename);
                $privateDisk->put($key, $bytes);
                $asset = Asset::create([
                    'organization_id' => $org->id,
                    'disk' => MediaStorage::PRIVATE_DISK,
                    'object_key' => $key,
                    'ulid' => $ulid,
                    'original_name' => $filename,
                    'media_type' => $mime,
                    'bytes' => strlen($bytes),
                    'sha256' => $sha256,
                    'scan_status' => 'clean',
                    'uploaded_by' => $owner->id,
                ]);
                $item = $create->handle($org, $folder, $owner, $asset, $title, $kind, $note, ['seeded' => true]);
                if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                    GenerateMediaRenditions::dispatchSync((int) $item->current_version_id);
                }
            }

            foreach ($tags as $tag) {
                $item->tags()->syncWithoutDetaching([$tag->id => ['organization_id' => $org->id]]);
            }

            $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
            $right = MediaRight::query()->firstOrCreate(
                ['organization_id' => $org->id, 'version_id' => $version->id],
                [
                    'rights_holder' => 'Elcomware Studio',
                    'license' => 'Owned — Perpetual',
                    'permitted_use' => $publish ? 'Public website, press and proposals.' : 'Internal workspace use.',
                    'public_use' => $publish,
                    'starts' => now()->subMonth()->toDateString(),
                ],
            );

            if ($publish) {
                DB::table('media_collection_entries')->insertOrIgnore([
                    'organization_id' => $org->id,
                    'collection_id' => $collection->id,
                    'item_id' => $item->id,
                    'position' => $collectionPosition,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $rendition = MediaRendition::query()
                    ->where('version_id', $version->id)
                    ->where('preset', 'thumb_640')
                    ->where('job_status', 'ready')
                    ->with('asset')
                    ->first();

                if ($rendition?->asset !== null && $version->asset !== null) {
                    $ulid = is_string($version->asset->ulid) && $version->asset->ulid !== '' ? $version->asset->ulid : (string) Str::ulid();
                    $pubPath = $storage->publicRenditionKey($org->id, $library->code, $ulid, 'thumb_640');
                    if (! $publicDisk->exists($pubPath) && $privateDisk->exists($rendition->asset->object_key)) {
                        $publicDisk->put($pubPath, (string) $privateDisk->get($rendition->asset->object_key));
                    }

                    if ($siteId !== null && $approvalId !== null) {
                        $attExists = DB::table('media_attachments')
                            ->where('organization_id', $org->id)
                            ->where('version_id', $version->id)
                            ->where('mediable_type', 'campaign')
                            ->where('mediable_id', 1)
                            ->exists();
                        if (! $attExists) {
                            $attId = DB::table('media_attachments')->insertGetId([
                                'organization_id' => $org->id,
                                'version_id' => $version->id,
                                'mediable_type' => 'campaign',
                                'mediable_id' => 1,
                                'collection' => 'hero',
                                'position' => $collectionPosition,
                                'attached_by' => $owner->id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        } else {
                            $attId = (int) DB::table('media_attachments')
                                ->where('organization_id', $org->id)
                                ->where('version_id', $version->id)
                                ->where('mediable_type', 'campaign')
                                ->where('mediable_id', 1)
                                ->value('id');
                        }

                        MediaPublication::query()->updateOrCreate(
                            [
                                'organization_id' => $org->id,
                                'site_id' => (int) $siteId,
                                'public_path' => $pubPath,
                            ],
                            [
                                'attachment_id' => $attId,
                                'version_id' => $version->id,
                                'rendition_id' => $rendition->id,
                                'rights_id' => $right->id,
                                'approval_id' => (int) $approvalId,
                                'published_by' => $owner->id,
                                'published_at' => now(),
                                'withdrawn_at' => null,
                            ],
                        );
                    }
                }
            }

            return $item;
        };

        // 1 and 2. Website & CMS and Brand: official files from the seeder assets, published, with default slots.
        app(BrandWebsiteLibrary::class)->seed($org, $owner);

        // 3. Shared, Personnel, and Finance sample documents
        if ($shared = $libraries->get('shared')) {
            $general = $folderFor($shared, 'General');
            $seedItem($shared, $general, 'Workspace Operating Handbook', 'workspace-handbook.pdf', 'application/pdf', 'document', $this->samplePdf('Elcomware Workspace Operating Handbook'), 'Internal reference handbook.', [$launchTag]);
        }
        if ($people = $libraries->get('people')) {
            $policies = $folderFor($people, 'Policies');
            $seedItem($people, $policies, 'Leave & Remote Work Policy', 'leave-policy-2026.pdf', 'application/pdf', 'document', $this->samplePdf('Leave and Remote Work Policy 2026'), 'Restricted personnel policy.');
        }
        if ($finance = $libraries->get('finance')) {
            $statements = $folderFor($finance, 'Statements');
            $seedItem($finance, $statements, 'Q4 Treasury Summary', 'q4-treasury-summary.pdf', 'application/pdf', 'document', $this->samplePdf('Q4 2026 Treasury Summary'), 'Restricted finance statement.');
        }

        // 4. Every seeded Delivery project space gets realistic Briefs / Deliverables / Handover files.
        $projectSpaces = $libraries->filter(static fn (MediaLibrary $l): bool => $l->scope_type === 'project');
        foreach ($projectSpaces as $pSpace) {
            $briefs = $folderFor($pSpace, 'Briefs');
            $deliverables = $folderFor($pSpace, 'Deliverables');
            $handover = $folderFor($pSpace, 'Handover');
            $seedItem($pSpace, $briefs, $pSpace->title.' — Project Brief', 'project-brief.pdf', 'application/pdf', 'document', $this->samplePdf($pSpace->title.' - Project Brief'), 'Signed discovery brief.');
            $seedItem($pSpace, $deliverables, $pSpace->title.' — Architecture Mockup', 'architecture-mockup.png', 'image/png', 'image', $this->samplePng([42, 86, 118], [238, 224, 196]), 'Approved sprint review visual.', [$launchTag]);
            $seedItem($pSpace, $handover, $pSpace->title.' — Release Checklist', 'release-checklist.pdf', 'application/pdf', 'document', $this->samplePdf($pSpace->title.' - Release Checklist'), 'Final handover checklist.');
        }
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $topRgb
     * @param  array{0: int, 1: int, 2: int}  $bottomRgb
     */
    private function samplePng(array $topRgb, array $bottomRgb): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $w = 640;
            $h = 360;
            $img = imagecreatetruecolor($w, $h);
            if ($img !== false) {
                for ($y = 0; $y < $h; $y++) {
                    $t = $y / max(1, $h - 1);
                    $r = max(0, min(255, (int) round($topRgb[0] * (1 - $t) + $bottomRgb[0] * $t)));
                    $g = max(0, min(255, (int) round($topRgb[1] * (1 - $t) + $bottomRgb[1] * $t)));
                    $b = max(0, min(255, (int) round($topRgb[2] * (1 - $t) + $bottomRgb[2] * $t)));
                    $col = imagecolorallocate($img, $r, $g, $b);
                    if ($col !== false) {
                        imageline($img, 0, $y, $w, $y, $col);
                    }
                }
                ob_start();
                imagepng($img);
                $bytes = (string) ob_get_clean();
                imagedestroy($img);
                if ($bytes !== '') {
                    return $bytes;
                }
            }
        }

        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function samplePdf(string $heading): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $heading);
        $stream = "BT /F1 18 Tf 50 740 Td ({$escaped}) Tj ET\n";
        $len = strlen($stream);

        return "%PDF-1.4\n"
            ."1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
            ."2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n"
            ."3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>endobj\n"
            ."4 0 obj<< /Length {$len} >>stream\n{$stream}endstream\nendobj\n"
            ."5 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj\n"
            ."xref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000241 00000 n \n0000000360 00000 n \n"
            ."trailer<< /Size 6 /Root 1 0 R >>\nstartxref\n430\n%%EOF\n";
    }
}
