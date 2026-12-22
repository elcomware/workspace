<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Finance\Services\BankReconciliation;

final class BankReconciliationController
{
    public function preview(Request $request, Organization $organization, BankReconciliation $service): JsonResponse
    {
        $this->validate($request, false);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($service->prepare($organization, $user, $request->integer('entity'), $request->integer('bank_id'), $request->string('from')->toString(), $request->string('through')->toString(), $request->string('opening')->toString(), $request->string('closing')->toString(), $request->string('source_reference')->toString()), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, Organization $organization, BankReconciliation $service): JsonResponse
    {
        $this->validate($request, true);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($service->confirm($organization, $user, $request->integer('entity'), $request->integer('bank_id'), $request->string('from')->toString(), $request->string('through')->toString(), $request->string('opening')->toString(), $request->string('closing')->toString(), $request->string('source_reference')->toString(), $request->string('receipt')->toString()), 201, ['Cache-Control' => 'private, no-store']);
    }

    public function history(Request $request, Organization $organization, BankReconciliation $service): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($service->history($organization, $user, $request->integer('entity'), $request->integer('bank_id')), headers: ['Cache-Control' => 'private, no-store']);
    }

    private function validate(Request $request, bool $confirm): void
    {
        $request->headers->set('Accept', 'application/json');
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'string', 'date_format:Y-m-d'], 'through' => ['required', 'string', 'date_format:Y-m-d'],
            'opening' => ['required', 'string', 'max:22'], 'closing' => ['required', 'string', 'max:22'],
            'source_reference' => ['required', 'string', 'max:180'], 'complete_statement' => ['accepted'],
        ] + ($confirm ? ['confirmed' => ['accepted'], 'receipt' => ['required', 'string', 'max:4096']] : []));
    }
}
