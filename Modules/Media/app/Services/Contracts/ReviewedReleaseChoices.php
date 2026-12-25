<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Access\AccessControl;
use App\Contracts\Commerce\DigitalReleaseChoice;
use App\Contracts\Commerce\DigitalReleaseChoicePage;
use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;

/** Bounded metadata only; this query never contacts the file store. */
final class ReviewedReleaseChoices implements DigitalReleaseChoices
{
    private const int LIMIT = 25;

    public function __construct(private readonly AccessControl $access) {}

    public function page(User $actor, Organization $organization, string $search = '', ?int $beforeId = null): DigitalReleaseChoicePage
    {
        $query = $this->candidates($actor, $organization);
        $search = trim($search);
        if ($query === null || mb_strlen($search) > 80 || ($beforeId !== null && $beforeId < 1)) {
            return new DigitalReleaseChoicePage;
        }
        if ($search !== '') {
            $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search));
            $query->whereRaw("LOWER(r.label) LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
        }
        if ($beforeId !== null) {
            $query->where('r.id', '<', $beforeId);
        }
        $rows = $query->orderByDesc('r.id')->limit(self::LIMIT + 1)->get(['r.id', 'r.label', 'v.revision']);
        $options = [];
        foreach ($rows->take(self::LIMIT) as $row) {
            $options[] = new DigitalReleaseChoice((int) $row->id, (string) $row->label, (int) $row->revision);
        }

        return new DigitalReleaseChoicePage($options, $rows->count() > self::LIMIT ? $options[self::LIMIT - 1]->id : null);
    }

    public function canSelect(User $actor, Organization $organization, int $releaseId): bool
    {
        if ($releaseId < 1) {
            return false;
        }

        return $this->candidates($actor, $organization)?->where('r.id', $releaseId)->exists() ?? false;
    }

    private function candidates(User $actor, Organization $organization): ?Builder
    {
        if (! $actor->hasVerifiedEmail() || ! $this->access->hasPermission($actor, $organization, 'catalogue.manage')) {
            return null;
        }
        // A generic library view may result from a partial item grant. Limit this
        // catalogue-wide metadata selector to its active owner until delegated scope is implemented.
        $member = $this->access->activeMembership($actor, $organization);
        if ($member === null) {
            return null;
        }
        $library = MediaLibrary::query()->where('owner_id', $member->id)->where('organization_id', $organization->id)->where('code', PrivateReleaseEligibility::SPACE)
            ->where('module', 'catalogue')->where('visibility', 'private')->where('classification', 'internal')
            ->whereNull(['scope_type', 'scope_id', 'archived_at', 'team_icon'])->where('restricted_root', false)->first();
        if (! $library instanceof MediaLibrary || ! Gate::forUser($actor)->allows('view', $library)) {
            return null;
        }

        // Both original and evidence must still belong to this exact library. Rights, scan and byte checks are deliberately separate.
        return DB::table('media_digital_releases as r')
            ->join('media_versions as v', fn ($join) => $join->on('v.organization_id', '=', 'r.organization_id')->on('v.id', '=', 'r.version_id'))
            ->join('media_items as i', fn ($join) => $join->on('i.organization_id', '=', 'r.organization_id')->on('i.id', '=', 'v.item_id'))
            ->join('media_versions as ev', fn ($join) => $join->on('ev.organization_id', '=', 'r.organization_id')->on('ev.id', '=', 'r.evidence_version_id'))
            ->join('media_items as ei', fn ($join) => $join->on('ei.organization_id', '=', 'r.organization_id')->on('ei.id', '=', 'ev.item_id'))
            ->where('r.organization_id', $organization->id)->whereNull('r.withdrawn_at')
            ->where('i.library_id', $library->id)->where('ei.library_id', $library->id)
            ->whereNull(['i.trashed_at', 'ei.trashed_at']);
    }
}
