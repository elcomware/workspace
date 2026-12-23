<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Manager-only covers exact launches, not historical team membership inferred today. */
final class TalentMatrixCohorts
{
    public function __construct(private readonly AccessControl $access, private readonly TalentMatrix $matrix) {}

    /** @return array<string,mixed> */
    public function page(Organization $org, Membership $actor, ?int $cycle, ?int $launch, ?int $before): array
    {
        return DB::transaction(function () use ($org, $actor, $cycle, $launch, $before): array {
            $this->access->lockGlobalPermission($org, $actor, 'performance.manage');
            abort_unless(($cycle === null) === ($launch === null), 422);
            $selected = null;
            $issue = null;
            if ($cycle !== null && $launch !== null) {
                try {
                    $selected = $this->matrix->cohort($org, $actor, $cycle, $launch);
                } catch (ValidationException $error) {
                    if (! array_key_exists('cohort', $error->errors())) {
                        throw $error;
                    }
                    // Do not silently truncate an oversized cohort or redirect back to itself.
                    $issue = __('Choose a smaller confirmed review cohort.');
                }
            }

            $rows = DB::table('review_questionnaire_launches as l')
                ->join('review_cycles as c', fn (JoinClause $j) => $j->on('c.organization_id', 'l.organization_id')->on('c.id', 'l.cycle_id'))
                ->join('review_roster_proposals as r', fn (JoinClause $j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
                ->where('l.organization_id', $org->id)->where('c.workflow', 'questionnaire')
                ->whereIn('r.scope', ['organization', 'unit', 'team'])
                ->when($before !== null, fn ($q) => $q->where('l.id', '<', $before))
                ->orderByDesc('l.id')->limit(26)
                ->get(['l.id', 'l.cycle_id', 'c.name as cycle_name', 'r.scope', 'r.as_of', 'l.launched_at']);
            $page = $rows->take(25);
            $launches = $page->map(static fn (\stdClass $row): array => [
                'id' => (int) $row->id, 'cycleId' => (int) $row->cycle_id,
                'cycleName' => (string) $row->cycle_name, 'scope' => (string) $row->scope,
                'confirmedAsOf' => substr((string) $row->as_of, 0, 10),
                'launchedAt' => Carbon::parse((string) $row->launched_at)->toIso8601String(),
            ])->values()->all();
            $last = $page->last();
            $this->access->lockGlobalPermission($org, $actor, 'performance.manage');

            return [
                'launches' => $launches, 'before' => $before,
                'next' => $rows->count() > 25 && $last !== null ? (int) $last->id : null,
                'selection' => $cycle !== null && $launch !== null ? ['cycleId' => $cycle, 'launchId' => $launch] : null,
                'matrix' => $selected, 'issue' => $issue,
            ];
        }, 3);
    }
}
