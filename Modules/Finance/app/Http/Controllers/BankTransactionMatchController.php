<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Services\BankMatchCandidates;

final class BankTransactionMatchController
{
    public function __construct(private readonly SetBankTransactionMatch $matches) {}

    public function candidates(Request $request, Organization $organization, BankMatchCandidates $candidates): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'bank_transaction_id' => ['required', 'integer', 'min:1'],
            'after' => ['sometimes', 'integer', 'min:1'],
        ]);

        return response()->json($candidates->forTransaction($organization, $user, $request->integer('entity'),
            $request->integer('bank_id'), $request->integer('bank_transaction_id'), $request->integer('after')),
            headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'bank_transaction_id' => ['required', 'integer', 'min:1'],
            'journal_line_id' => ['required', 'integer', 'min:1'],
        ]);
        $match = $this->matches->match($organization, $user, $request->integer('entity'),
            $request->integer('bank_id'), $request->integer('bank_transaction_id'), $request->integer('journal_line_id'));

        return response()->json(['matchId' => $match->id], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function destroy(Request $request, Organization $organization): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'bank_transaction_id' => ['required', 'integer', 'min:1'],
            'match_id' => ['required', 'integer', 'min:1'],
        ]);
        $this->matches->unmatch($organization, $user, $request->integer('entity'),
            $request->integer('bank_id'), $request->integer('bank_transaction_id'), $request->integer('match_id'));

        return response()->json(['matchId' => null], headers: ['Cache-Control' => 'private, no-store']);
    }
}
