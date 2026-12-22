<?php

namespace App\Support;

use App\Contracts\Access\ConfigurationApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FinancialConfigurationReviewLinks
{
    /**
     * The caller passes only already-visible protected approval IDs. Match the
     * stored binding without returning it, or any source/reviewer details.
     *
     * @param  list<int>  $visibleIds
     * @return array<int, array{kind:'tax'|'payroll', entityId:int, versionId:int}>
     */
    public function forVisible(int $organizationId, array $visibleIds, bool $finance, bool $payroll): array
    {
        if ($visibleIds === []) {
            return [];
        }

        $links = [];
        $ambiguous = [];
        // Only emit targets the current Access desk can route to correctly.
        foreach ([FinancialConfigurationKind::Tax, FinancialConfigurationKind::Payroll] as $kind) {
            $allowed = $kind === FinancialConfigurationKind::Tax ? $finance : $payroll;
            if (! $allowed || ! Schema::hasTable($kind->table())) {
                continue;
            }

            $rows = DB::table($kind->table().' as review')
                ->join('approval_requests as approval', function ($join): void {
                    $join->on('approval.organization_id', '=', 'review.organization_id')
                        ->on('approval.id', '=', 'review.approval_id')
                        ->on('approval.protected_binding', '=', 'review.fingerprint');
                })
                ->where('review.organization_id', $organizationId)
                ->where('approval.protected_purpose', ConfigurationApproval::PURPOSE)
                ->whereIntegerInRaw('review.approval_id', $visibleIds)
                ->get(['review.approval_id', 'review.legal_entity_id', 'review.version_id']);

            foreach ($rows as $row) {
                $id = (int) $row->approval_id;
                if (isset($links[$id]) || isset($ambiguous[$id])) {
                    unset($links[$id]);
                    $ambiguous[$id] = true;

                    continue;
                }
                $links[$id] = [
                    'kind' => $kind === FinancialConfigurationKind::Tax ? 'tax' : 'payroll',
                    'entityId' => (int) $row->legal_entity_id,
                    'versionId' => (int) $row->version_id,
                ];
            }
        }

        return $links;
    }
}
