<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;

/** Read the recorded comparison, never recalculate it or touch the ledger. */
final class RecordedBankReconciliationEvidenceController
{
    public function __invoke(Request $request, Organization $organization, string $record): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $id = filter_var($record, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1']]);
        $row = DB::table('bank_reconciliation_records')
            ->where('organization_id', $organization->id)
            ->where('legal_entity_id', $request->integer('entity'))
            ->where('bank_id', $request->integer('bank_id'))
            ->where('id', $id)
            ->first(['id', 'from', 'through', 'currency', 'source_reference', 'evidence_at', 'recorded_at', 'evidence']);
        abort_if($row === null, 404);
        try {
            $snapshot = json_decode((string) $row->evidence, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(409);
        }
        abort_unless(is_array($snapshot) && is_array($snapshot['statement'] ?? null) && is_array($snapshot['ledger'] ?? null) && is_array($snapshot['matches'] ?? null), 409);
        $statement = $snapshot['statement'];
        $ledger = $snapshot['ledger'];
        abort_unless(($ledger['state'] ?? null) === 'available', 409);
        $totals = $this->decimals($statement, ['opening', 'closing', 'inflow', 'outflow', 'movement', 'computedClosing', 'difference']);
        $book = $this->decimals($ledger, ['opening', 'closing', 'movement', 'openingGap', 'closingGap', 'movementGap']);
        abort_unless(is_int($statement['rows'] ?? null) && $statement['rows'] >= 0 && is_int($ledger['unmatchedLines'] ?? null) && $ledger['unmatchedLines'] >= 0, 409);
        $matches = [];
        foreach (['matched', 'unmatched', 'legacy', 'reversed', 'review'] as $state) {
            $match = $snapshot['matches'][$state] ?? null;
            abort_unless(is_array($match) && is_int($match['rows'] ?? null) && $match['rows'] >= 0, 409);
            $matches[$state] = $this->decimals($match, ['movement']) + ['rows' => $match['rows']];
        }

        return response()->json([
            'id' => (int) $row->id, 'from' => (string) $row->from, 'through' => (string) $row->through,
            'currency' => (string) $row->currency, 'sourceReference' => (string) $row->source_reference,
            'recordedAt' => (string) $row->recorded_at, 'evidenceAt' => (string) $row->evidence_at,
            'statement' => $totals + ['rows' => $statement['rows']],
            'ledger' => $book + ['unmatchedLines' => $ledger['unmatchedLines']],
            'matches' => $matches,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  list<string>  $keys
     * @return array<string,string>
     */
    private function decimals(array $source, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $source[$key] ?? null;
            abort_unless(is_string($value) && preg_match('/\A-?\d{1,30}\.\d{4}\z/', $value) === 1, 409);
            $out[$key] = $value;
        }

        return $out;
    }
}
