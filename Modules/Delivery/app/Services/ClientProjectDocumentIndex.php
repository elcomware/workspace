<?php

namespace Modules\Delivery\Services;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentSource;
use App\Models\User;
use App\Support\ClientDocumentQuery;
use Illuminate\Support\Facades\DB;

final class ClientProjectDocumentIndex implements ClientDocumentSource
{
    /** @param list<ClientDocumentProjectScope> $projects */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
    {
        if (! $viewer->hasVerifiedEmail() || ($kind !== null && $kind !== ClientDocumentKind::Deliverable) || $projects === [] || $limit < 1 || $limit > self::MAX_BATCH) {
            return [];
        }
        $index = [];
        foreach ($projects as $scope) {
            $index[$scope->projectId] = $scope;
        }
        $query = DB::table('deliverable_versions as v')->join('deliverables as d', fn ($j) => $j->on('v.organization_id', 'd.organization_id')->on('v.deliverable_id', 'd.id'))
            ->join('projects as p', fn ($j) => $j->on('d.organization_id', 'p.organization_id')->on('d.project_id', 'p.id'))
            ->whereNotNull('v.published_at')->where('p.client_access', true)->select(['v.id', 'v.revision', 'v.file_id', 'v.review_status', 'd.title', 'p.id as project_id'])->selectRaw('DATE(v.published_at) AS date');
        ClientDocumentQuery::projects($query, $projects, 'p.organization_id', 'p.id', 'p.account_id');
        ClientDocumentQuery::search($query, $search, ['d.title', 'p.name']);
        $entries = [];
        foreach (ClientDocumentQuery::order($query, ClientDocumentKind::Deliverable, 'DATE(v.published_at)', 'v.id', $after)->limit($limit)->get() as $row) {
            $scope = $index[$row->project_id];
            $entries[] = new ClientDocumentEntry(ClientDocumentKind::Deliverable, (int) $row->id, (string) $row->date, $row->title, 'v'.$row->revision, $row->review_status, null, $scope->url.'?view=files', $row->file_id === null ? null : $scope->url.'/versions/'.$row->id.'/asset');
        }

        return $entries;
    }
}
