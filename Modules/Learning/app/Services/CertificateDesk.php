<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCompletionRecord;

/** Bounded record register; artifact integrity and current validity only checked for the selected record. */
final readonly class CertificateDesk
{
    public function __construct(private CredentialDirectory $credentials, private CompletionEvidence $evidence) {}

    /** @return array<string,mixed> */
    public function load(Organization $organization, string $search, string $state, int $page, ?int $grant): array
    {
        $latest = DB::table('learning_credentials')->where('organization_id', $organization->id)->selectRaw('completion_record_id, MAX(revision) AS revision')->groupBy('completion_record_id');
        $base = DB::table('learning_completion_records as r')
            ->leftJoinSub($latest, 'l', 'r.id', '=', 'l.completion_record_id')
            ->leftJoin('learning_credentials as c', fn ($join) => $join->on('r.organization_id', 'c.organization_id')->on('r.id', 'c.completion_record_id')->on('l.revision', 'c.revision'))
            ->where('r.organization_id', $organization->id)
            ->select(['r.grant_id', 'r.learner_name', 'r.course_title', 'r.locale', 'r.recorded_at', 'c.reference', 'c.issued_at'])
            ->selectRaw("CASE WHEN c.id IS NULL THEN 'unissued' WHEN EXISTS (SELECT 1 FROM learning_credential_events e WHERE e.organization_id = c.organization_id AND e.credential_id = c.id AND e.kind = 'withdrawn') THEN 'withdrawn' ELSE c.state END AS state");
        $registered = DB::query()->fromSub($base, 'recorded');
        $stats = (clone $registered)->selectRaw("COUNT(*) AS recorded, SUM(CASE WHEN state = 'ready' THEN 1 ELSE 0 END) AS rendered, SUM(CASE WHEN state = 'unissued' THEN 1 ELSE 0 END) AS unissued, SUM(CASE WHEN state = 'pending' OR state = 'failed' THEN 1 ELSE 0 END) AS processing, SUM(CASE WHEN state = 'withdrawn' THEN 1 ELSE 0 END) AS withdrawn")->first();
        if ($search !== '') {
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $registered->where(fn ($q) => $q->whereRaw("lower(learner_name) like ? escape '!'", [$needle])->orWhereRaw("lower(course_title) like ? escape '!'", [$needle])->orWhereRaw("lower(reference) like ? escape '!'", [$needle]));
        }
        if ($state !== 'all') {
            $registered->where('state', $state);
        }
        $list = $registered->orderByDesc('recorded_at')->orderByDesc('grant_id')->paginate(20, ['*'], 'page', $page);
        $rows = array_map(fn ($row) => ['grantId' => (int) $row->grant_id, 'learner' => $row->learner_name, 'course' => $row->course_title, 'locale' => $row->locale, 'reference' => $row->reference, 'state' => $row->state, 'recordedAt' => $row->recorded_at, 'issuedAt' => $row->issued_at], $list->items());
        $grant ??= $rows[0]['grantId'] ?? null;
        $record = $grant === null ? null : LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', $grant)->firstOrFail();
        $selected = null;
        if ($record !== null) {
            $issued = $this->credentials->forRecord($record, true);
            $selected = ['grantId' => $record->grant_id, 'learner' => $record->learner_name, 'course' => $record->course_title, 'issuer' => $record->issuer_name, 'locale' => $record->locale, 'reference' => $record->reference, 'recordedAt' => $record->recorded_at->toIso8601String(), 'evidence' => $record->evidence, 'reviewNeeded' => $this->evidence->reviewNeeded($record), 'credential' => $issued[0] ?? null];
        }

        return ['stats' => ['recorded' => (int) ($stats->recorded ?? 0), 'rendered' => (int) ($stats->rendered ?? 0), 'unissued' => (int) ($stats->unissued ?? 0), 'processing' => (int) ($stats->processing ?? 0), 'withdrawn' => (int) ($stats->withdrawn ?? 0)], 'rows' => $rows, 'selected' => $selected, 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage(), 'search' => $search, 'state' => $state];
    }
}
