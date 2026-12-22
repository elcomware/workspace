<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Finance\Services\BankStatementComparison;

final class BankStatementComparisonController
{
    public function __invoke(Request $request, Organization $organization, BankStatementComparison $comparison): JsonResponse
    {
        // Never redirect validation failures with sensitive balances in flashed form input.
        $request->headers->set('Accept', 'application/json');
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'string', 'date_format:Y-m-d'],
            'through' => ['required', 'string', 'date_format:Y-m-d'],
            'opening' => ['required', 'string', 'max:22'],
            'closing' => ['required', 'string', 'max:22'],
        ]);

        return response()->json($comparison->preview(
            $organization, $user, $request->integer('entity'), $request->integer('bank_id'),
            $request->string('from')->toString(), $request->string('through')->toString(),
            $request->string('opening')->toString(), $request->string('closing')->toString(),
        ), headers: ['Cache-Control' => 'private, no-store']);
    }
}
