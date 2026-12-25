<?php

namespace Modules\Finance\Services;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentSource;
use App\Models\User;
use App\Support\ClientDocumentQuery;
use Illuminate\Support\Facades\DB;

final class ClientInvoiceDocumentIndex implements ClientDocumentSource
{
    /** @param list<ClientDocumentProjectScope> $projects */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
    {
        if (! $viewer->hasVerifiedEmail() || ($kind !== null && $kind !== ClientDocumentKind::Invoice) || $projects === [] || $limit < 1 || $limit > self::MAX_BATCH) {
            return [];
        }
        $index = [];
        foreach ($projects as $scope) {
            $index[$scope->projectId] = $scope;
        }
        // Finance owns invoice metadata; current account/project authority is
        // passed freshly by Portal, not inferred from an old contact or order.
        $query = DB::table('invoices as i')->whereIn('i.status', ['issued', 'paid', 'partial', 'partially_paid', 'overdue'])->whereNotNull('i.issued_on')
            ->select(['i.id', 'i.reference', 'i.status', 'i.project_id'])->selectRaw('DATE(i.issued_on) AS date');
        ClientDocumentQuery::projects($query, $projects, 'i.organization_id', 'i.project_id', 'i.account_id');
        ClientDocumentQuery::search($query, $search, ['i.reference']);
        $entries = [];
        foreach (ClientDocumentQuery::order($query, ClientDocumentKind::Invoice, 'DATE(i.issued_on)', 'i.id', $after)->limit($limit)->get() as $row) {
            $scope = $index[$row->project_id];
            $entries[] = new ClientDocumentEntry(ClientDocumentKind::Invoice, (int) $row->id, (string) $row->date, $scope->name, $row->reference, 'issued', null, $scope->url.'?view=invoices');
        }

        return $entries;
    }
}
