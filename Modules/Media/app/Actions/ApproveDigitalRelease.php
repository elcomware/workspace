<?php

namespace Modules\Media\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaDigitalRelease;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;

/** Future privileged staff review entry point only; no route or automatic release approval. */
final class ApproveDigitalRelease
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit, private readonly PrivateReleaseEligibility $eligibility) {}

    public function handle(Organization $organization, Membership $actor, int $versionId, int $rightId, string $label, mixed $commercialDistributionReviewed): MediaDigitalRelease
    {
        $user = User::query()->find($actor->user_id);
        if ($actor->organization_id !== $organization->id || ! $user instanceof User || ! $this->access->hasPermission($user, $organization, 'access.manage')) {
            throw new AuthorizationException;
        }
        $label = trim($label);
        if ($commercialDistributionReviewed !== true || $label === '' || mb_strlen($label) > 80 || preg_match('/[\p{C}]/u', $label) === 1) {
            throw self::invalid();
        }
        $facts = $this->eligibility->inspect($organization->id, $versionId, $rightId);
        if ($facts === null || ! Gate::forUser($user)->allows('view', $facts->version->item->library)) {
            throw self::invalid();
        }
        // The potentially large hash read runs before locking the database; stored
        // originals are immutable Media versions. Re-read all metadata under locks.
        if (! $this->eligibility->verifiesBytes($facts->asset) || ! $this->eligibility->verifiesBytes($facts->evidence)) {
            throw self::invalid();
        }

        return DB::transaction(function () use ($organization, $actor, $user, $versionId, $rightId, $label, $facts): MediaDigitalRelease {
            $currentActor = $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
            $library = MediaLibrary::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($facts->version->item->library_id);
            $itemIds = array_values(array_unique([$facts->version->item_id, $facts->evidenceVersion->item_id]));
            sort($itemIds, SORT_NUMERIC);
            $lockedIds = MediaItem::query()->where('organization_id', $organization->id)->where('library_id', $library->id)->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if ($lockedIds !== $itemIds) {
                throw self::invalid();
            }
            foreach ([['media_versions', $versionId], ['media_versions', $facts->evidenceVersion->id], ['assets', $facts->asset->id], ['media_rights', $rightId], ['media_scans', $facts->scan->id], ['assets', $facts->evidence->id]] as [$table, $id]) {
                DB::table($table)->where('organization_id', $organization->id)->where('id', $id)->lockForUpdate()->firstOrFail();
            }
            $current = $this->eligibility->inspect($organization->id, $versionId, $rightId);
            if ($current === null || ! Gate::forUser($user)->allows('view', $library) || $current->contentFingerprint !== $facts->contentFingerprint || $current->rightsFingerprint !== $facts->rightsFingerprint || $current->scanFingerprint !== $facts->scanFingerprint) {
                throw self::invalid();
            }
            $existing = MediaDigitalRelease::query()->where('organization_id', $organization->id)->where('version_id', $versionId)->where('label', $label)->first();
            if ($existing instanceof MediaDigitalRelease) {
                if ($this->eligibility->matches($existing, $current)) {
                    return $existing;
                }
                throw self::invalid();
            }
            $release = MediaDigitalRelease::create([
                'organization_id' => $organization->id, 'item_id' => $current->version->item_id, 'version_id' => $versionId, 'rights_id' => $rightId, 'evidence_version_id' => $current->evidenceVersion->id,
                'scan_id' => $current->scan->id, 'label' => $label, 'content_fingerprint' => $current->contentFingerprint, 'rights_fingerprint' => $current->rightsFingerprint,
                'scan_fingerprint' => $current->scanFingerprint, 'approved_by' => $currentActor->id, 'approved_at' => now(),
            ]);
            $this->audit->record($organization, $currentActor, 'media.digital_release_approved', 'digital_release', $release->id, ['version_id' => $versionId, 'rights_id' => $rightId]);

            return $release;
        });
    }

    private static function invalid(): ValidationException
    {
        return ValidationException::withMessages(['release' => __('media-release.needs_review')]);
    }
}
