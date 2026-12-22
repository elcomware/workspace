<?php

namespace Modules\Finance\Services;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class AccountingYearNotRecorded extends RuntimeException
{
    public function __construct(
        public readonly int $entityId,
        public readonly string $through,
        public readonly ?int $accountId = null,
    ) {
        parent::__construct(__('No accounting year is recorded for this date. Choose a start date to run the report.'));
    }

    /** @return array{code:'accounting_year_not_recorded',entityId:int,accountId:?int,from:null,through:string} */
    public function state(): array
    {
        return [
            'code' => 'accounting_year_not_recorded', 'entityId' => $this->entityId,
            'accountId' => $this->accountId, 'from' => null, 'through' => $this->through,
        ];
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'reportIssue' => $this->state()], 422, ['Cache-Control' => 'private, no-store']);
        }

        return response($this->getMessage(), 422, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
