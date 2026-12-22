<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;

/** Stable, bounded pages of already recorded reconciliations. */
final class RecordedBankReconciliationHistoryController
{
    private const PAGE_SIZE = 20;

    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1'], 'before' => ['sometimes', 'required', 'integer', 'min:1']]);
        $entity = $request->integer('entity');
        $bank = $request->integer('bank_id');
        BankAccount::query()->ofEntity($organization->id, $entity)->whereKey($bank)->firstOrFail();
        $query = DB::table('bank_reconciliation_records')->where('organization_id', $organization->id)->where('legal_entity_id', $entity)->where('bank_id', $bank);
        if ($request->filled('before')) {
            $cursor = (clone $query)->where('id', $request->integer('before'))->first(['id', 'through']);
            abort_if($cursor === null, 404);
            $query->where(static function (Builder $q) use ($cursor): void {
                $q->where('through', '<', $cursor->through)->orWhere(static fn (Builder $same) => $same->where('through', $cursor->through)->where('id', '<', $cursor->id));
            });
        }
        $rows = $query->orderByDesc('through')->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get(['id', 'from', 'through', 'currency', 'closing', 'source_reference', 'recorded_at', 'evidence_at']);
        $page = $rows->take(self::PAGE_SIZE);
        $olderBefore = $rows->count() > self::PAGE_SIZE ? (string) $page->last()->id : null;

        return response()->json(['rows' => $page->map(static fn (object $r): array => [
            'id' => (int) $r->id, 'from' => (string) $r->from, 'through' => (string) $r->through, 'currency' => (string) $r->currency,
            'closing' => (string) $r->closing, 'sourceReference' => (string) $r->source_reference,
            'recordedAt' => (string) $r->recorded_at, 'evidenceAt' => (string) $r->evidence_at,
        ])->values()->all(), 'olderBefore' => $olderBefore], headers: ['Cache-Control' => 'private, no-store']);
    }
}
