<?php

namespace Modules\Learning\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;

/** Learner-centred staff directory; detail computations run only for its selected authorized course. */
final readonly class LearnerDesk
{
    public function __construct(private LearningRegister $register, private LearningTranscript $transcripts, private CredentialDirectory $credentials) {}

    /** @return array<string,mixed> */
    public function load(Organization $organization, Membership $actor, string $search, string $state, int $page, int $perPage, ?int $learner, ?int $grant, string $tab, int $detailPage, int $tabPage = 1): array
    {
        $base = $this->register->base($organization);
        $stats = DB::query()->fromSub(clone $base, 'enrolments')->selectRaw("COUNT(*) AS total, COUNT(DISTINCT user_id) AS learners, SUM(CASE WHEN state = 'active' THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN state = 'suspended' THEN 1 ELSE 0 END) AS suspended, SUM(CASE WHEN state = 'expired' THEN 1 ELSE 0 END) AS expired, SUM(CASE WHEN completion_id IS NOT NULL THEN 1 ELSE 0 END) AS completed, SUM(CASE WHEN state = 'active' AND completion_id IS NULL THEN 1 ELSE 0 END) AS in_progress")->first();
        $matching = DB::query()->fromSub(clone $base, 'matches')->select('user_id');
        if ($search !== '') {
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $matching->where(fn (Builder $q) => $q->whereRaw("LOWER(learner) LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("LOWER(course) LIKE ? ESCAPE '!'", [$needle]));
        }
        if ($state !== 'all') {
            $matching->where('state', $state);
        }
        $people = DB::query()->fromSub(clone $base, 'enrolments')->whereIn('user_id', $matching)
            ->select(['user_id', 'learner'])->selectRaw('COUNT(*) AS enrolments, MIN(state) AS first_state, MAX(state) AS last_state')
            ->groupBy('user_id', 'learner')->orderBy('learner')->orderBy('user_id')->paginate($perPage, ['*'], 'page', $page);
        $rows = [];
        foreach ($people->items() as $person) {
            $rows[] = ['id' => (int) $person->user_id, 'learner' => $person->learner, 'state' => $person->first_state === $person->last_state ? $person->first_state : 'mixed', 'enrolments' => (int) $person->enrolments];
        }
        $chosen = $learner ?? ($rows[0]['id'] ?? null);
        $person = collect($rows)->firstWhere('id', $chosen);
        abort_if($learner !== null && $person === null, 404);
        $selected = null;
        if ($person !== null) {
            $enrolments = $base->where('g.user_id', $person['id'])
                ->selectSub(DB::table('learning_progress as p')->selectRaw('COUNT(*)')->whereColumn('p.organization_id', 'g.organization_id')->whereColumn('p.grant_id', 'g.id'), 'completed_lessons')
                ->orderByDesc('g.id')->paginate(10, ['*'], 'detailPage', $detailPage);
            $details = [];
            foreach ($enrolments->items() as $row) {
                $details[] = ['id' => (int) $row->id, 'course' => $row->course, 'locale' => $row->locale, 'state' => $row->state, 'storedState' => $row->stored_state, 'startsAt' => $row->starts_at, 'endsAt' => $row->ends_at, 'completed' => (int) $row->completed_lessons, 'lessons' => (int) $row->lesson_count, 'completionRecorded' => $row->completion_id !== null, 'verified' => $row->email_verified_at !== null];
            }
            $detail = collect($details)->firstWhere('id', $grant ?? ($details[0]['id'] ?? null));
            abort_if($grant !== null && $detail === null, 404);
            $selected = [...$person, 'enrolments' => $details, 'enrolmentTotal' => $enrolments->total(), 'enrolmentPage' => $enrolments->currentPage(), 'enrolmentLastPage' => $enrolments->lastPage(), 'grant' => null, 'history' => [], 'historyLastPage' => 1, 'results' => null, 'documents' => null];
            if ($detail !== null) {
                $selected['grant'] = [...$detail, 'canSuspend' => $person['id'] !== $actor->user_id && in_array($detail['state'], ['active', 'not_started'], true), 'canResume' => $person['id'] !== $actor->user_id && $detail['storedState'] === 'suspended' && ($detail['endsAt'] === null || now()->lt($detail['endsAt']))];
                $grantRow = LearningGrant::query()->where('organization_id', $organization->id)->where('user_id', $person['id'])->whereKey($detail['id'])->firstOrFail();
                if ($tab === 'results') {
                    $selected['results'] = $this->transcripts->report($grantRow, $tabPage);
                } elseif ($tab === 'documents') {
                    $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('user_id', $person['id'])->where('grant_id', $grantRow->id)->first();
                    if ($record !== null) {
                        $selected['documents'] = ['reference' => $record->reference, 'recordedAt' => $record->recorded_at->toIso8601String(), 'credentials' => $this->credentials->forRecord($record)];
                    }
                } else {
                    $eventQuery = DB::table('learning_grant_events')->where('organization_id', $organization->id)->where('grant_id', $grantRow->id)->orderByDesc('id')->select(['id', 'from_state', 'to_state', 'reason', 'created_at']);
                    if ($tab === 'history') {
                        $eventPage = $eventQuery->paginate(20, ['*'], 'tabPage', $tabPage);
                        $selected['historyLastPage'] = $eventPage->lastPage();
                        $events = $eventPage->getCollection();
                    } else {
                        $events = $eventQuery->limit(3)->get();
                    }
                    $selected['history'] = $events->map(fn ($event) => ['id' => (int) $event->id, 'from' => $event->from_state, 'to' => $event->to_state, 'reason' => $event->reason, 'at' => $event->created_at])->all();
                }
            }
        } else {
            abort_if($grant !== null, 404);
        }

        return ['stats' => ['total' => (int) ($stats->total ?? 0), 'learners' => (int) ($stats->learners ?? 0), 'active' => (int) ($stats->active ?? 0), 'suspended' => (int) ($stats->suspended ?? 0), 'expired' => (int) ($stats->expired ?? 0), 'completed' => (int) ($stats->completed ?? 0), 'inProgress' => (int) ($stats->in_progress ?? 0)],
            'rows' => $rows, 'selected' => $selected, 'total' => $people->total(), 'page' => $people->currentPage(), 'perPage' => $people->perPage(), 'lastPage' => $people->lastPage(), 'search' => $search, 'state' => $state, 'tab' => $tab, 'tabPage' => $tabPage];
    }
}
