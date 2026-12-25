<?php

namespace Modules\Learning\Services;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentSource;
use App\Models\User;
use App\Support\ClientDocumentQuery;
use Illuminate\Support\Facades\DB;

/** Retained own learner documents. The buyer is not implicitly the participant. */
final class LearningDocumentIndex implements ClientDocumentSource
{
    /** @param list<ClientDocumentProjectScope> $projects */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
    {
        if (! $viewer->hasVerifiedEmail() || $limit < 1 || $limit > self::MAX_BATCH) {
            return [];
        }
        $entries = [];
        if ($kind === null || $kind === ClientDocumentKind::Certificate) {
            $rows = DB::table('learning_credentials as c')->join('learning_completion_records as r', fn ($j) => $j->on('c.organization_id', 'r.organization_id')->on('c.completion_record_id', 'r.id'))
                ->where('r.user_id', $viewer->id)->where('c.state', 'ready')
                ->select(['c.id', 'c.reference', 'r.course_title', 'r.locale', 'r.id as record_id'])
                ->selectRaw('DATE(c.issued_at) AS date')->selectRaw("CASE WHEN EXISTS (SELECT 1 FROM learning_credential_events e WHERE e.organization_id=c.organization_id AND e.credential_id=c.id AND e.kind='withdrawn') THEN 'withdrawn' WHEN EXISTS (SELECT 1 FROM learning_credential_events e WHERE e.organization_id=c.organization_id AND e.credential_id=c.id AND e.kind='superseded') THEN 'superseded' ELSE 'rendered' END AS state");
            ClientDocumentQuery::search($rows, $search, ['r.course_title', 'c.reference']);
            foreach (ClientDocumentQuery::order($rows, ClientDocumentKind::Certificate, 'DATE(c.issued_at)', 'c.id', $after)->limit($limit)->get() as $row) {
                $record = '/portal/learning/records/'.$row->record_id;
                $download = $record.'/certificate/'.$row->id;
                $entries[] = new ClientDocumentEntry(ClientDocumentKind::Certificate, (int) $row->id, (string) $row->date, $row->course_title, $row->reference, $row->state, $row->locale, $record, $download, $download.'?preview=1');
            }
        }
        if ($kind === null || $kind === ClientDocumentKind::Completion) {
            $rows = DB::table('learning_completion_records as r')->where('r.user_id', $viewer->id)->select(['r.id', 'r.reference', 'r.course_title', 'r.locale'])->selectRaw('DATE(r.recorded_at) AS date');
            ClientDocumentQuery::search($rows, $search, ['r.course_title', 'r.reference']);
            foreach (ClientDocumentQuery::order($rows, ClientDocumentKind::Completion, 'DATE(r.recorded_at)', 'r.id', $after)->limit($limit)->get() as $row) {
                $entries[] = new ClientDocumentEntry(ClientDocumentKind::Completion, (int) $row->id, (string) $row->date, $row->course_title, $row->reference, 'recorded', $row->locale, '/portal/learning/records/'.$row->id);
            }
        }
        if ($kind === null || $kind === ClientDocumentKind::Transcript) {
            $rows = DB::table('learning_grants as g')->join('learning_offerings as o', fn ($j) => $j->on('g.organization_id', 'o.organization_id')->on('g.offering_id', 'o.id')->on('g.release_id', 'o.release_id'))
                ->where('g.user_id', $viewer->id)->whereExists(fn ($q) => $q->selectRaw('1')->from('learning_attempts as a')->whereColumn('a.organization_id', 'g.organization_id')->whereColumn('a.grant_id', 'g.id')->whereColumn('a.user_id', 'g.user_id')->whereColumn('a.release_id', 'g.release_id'))
                ->select(['g.id', 'o.title', 'o.locale'])->selectRaw('DATE(g.starts_at) AS date');
            ClientDocumentQuery::search($rows, $search, ['o.title']);
            foreach (ClientDocumentQuery::order($rows, ClientDocumentKind::Transcript, 'DATE(g.starts_at)', 'g.id', $after)->limit($limit)->get() as $row) {
                $path = '/portal/learning/'.$row->id.'/transcript';
                $entries[] = new ClientDocumentEntry(ClientDocumentKind::Transcript, (int) $row->id, (string) $row->date, $row->title, null, 'available', $row->locale, $path, null, $path.'?print=1&preview=1');
            }
        }
        usort($entries, fn (ClientDocumentEntry $a, ClientDocumentEntry $b) => $b->order() <=> $a->order());

        return array_slice($entries, 0, $limit);
    }
}
