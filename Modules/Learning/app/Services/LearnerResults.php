<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\ClientLearningResults;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;

/** One selected owned course's canonical released grades and retained credentials; no private draft answers. */
final readonly class LearnerResults implements ClientLearningResults
{
    public function __construct(private LearningTranscript $transcripts, private CredentialDirectory $credentials, private CompletionEvidence $evidence) {}

    public function read(User $viewer, ?int $grantId, string $search, int $coursePage, int $page, string $tab): ?array
    {
        if (! $viewer->hasVerifiedEmail()) {
            return null;
        }
        $base = DB::table('learning_grants as g')
            ->join('learning_offerings as o', fn ($j) => $j->on('g.organization_id', 'o.organization_id')->on('g.offering_id', 'o.id')->on('g.release_id', 'o.release_id'))
            ->leftJoin('learning_completion_records as cr', fn ($j) => $j->on('g.organization_id', 'cr.organization_id')->on('g.id', 'cr.grant_id')->on('g.user_id', 'cr.user_id'))
            ->where('g.user_id', $viewer->id)->select(['g.id', 'o.title', 'o.locale', 'g.starts_at', 'g.ends_at', 'cr.id as record_id']);
        $filtered = clone $base;
        if ($search !== '') {
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $filtered->whereRaw("lower(o.title) like ? escape '!'", [$needle]);
        }
        $list = $filtered->orderByRaw('CASE WHEN cr.id IS NULL THEN 1 ELSE 0 END')->orderByDesc('g.id')->paginate(20, ['*'], 'coursePage', $coursePage);
        $describe = static fn ($row) => ['grantId' => (int) $row->id, 'course' => $row->title, 'locale' => $row->locale, 'startsAt' => $row->starts_at, 'endsAt' => $row->ends_at, 'recordId' => $row->record_id === null ? null : (int) $row->record_id];
        $courses = array_map($describe, $list->items());
        $selectedId = $grantId ?? ($courses[0]['grantId'] ?? null);
        $choice = $selectedId === null ? null : (clone $base)->where('g.id', $selectedId)->first();
        if ($grantId !== null && $choice === null) {
            return null;
        }
        $selected = $choice === null ? null : $describe($choice);
        if ($selected !== null && ! collect($courses)->contains(fn ($row) => $row['grantId'] === $selected['grantId'])) {
            $courses[] = $selected;
        }
        $transcript = null;
        $summary = null;
        $document = null;
        if ($selected !== null) {
            $grant = LearningGrant::query()->where('user_id', $viewer->id)->whereKey($selected['grantId'])->firstOrFail();
            $summary = $this->transcripts->summary($grant);
            if ($tab !== 'certificates') {
                $transcript = $this->transcripts->report($grant, $page);
            }
            if ($selected['recordId'] !== null) {
                $record = LearningCompletionRecord::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->where('user_id', $viewer->id)->whereKey($selected['recordId'])->first();
                if ($record !== null) {
                    $document = ['id' => $record->id, 'reference' => $record->reference, 'recordedAt' => $record->recorded_at->toIso8601String(), 'evidence' => $record->evidence, 'reviewNeeded' => $this->evidence->reviewNeeded($record), 'credentials' => $this->credentials->forRecord($record)];
                }
            }
        }

        return ['courses' => $courses, 'courseTotal' => $list->total(), 'coursePage' => $list->currentPage(), 'courseLastPage' => $list->lastPage(), 'search' => $search, 'tab' => $tab, 'selected' => $selected, 'summary' => $summary, 'transcript' => $transcript, 'document' => $document];
    }
}
