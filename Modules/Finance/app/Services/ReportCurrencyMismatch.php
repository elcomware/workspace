<?php

namespace Modules\Finance\Services;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class ReportCurrencyMismatch extends RuntimeException
{
    /** @param list<string> $currencies */
    public function __construct(
        public readonly int $entityId,
        public readonly string $expectedCurrency,
        public readonly array $currencies,
        public readonly ?string $from,
        public readonly string $through,
        public readonly ?int $accountId = null,
    ) {
        parent::__construct(__('Posted journal currencies do not match this entity’s currency. Balances are unavailable for this selection.'));
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'reportIssue' => $this->state()], 409);
        }

        return response($this->getMessage(), 409, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return array{code: 'posted_currency_mismatch', entityId: int, expectedCurrency: string, currencies: list<string>, from: ?string, through: string, accountId: ?int} */
    public function state(): array
    {
        return [
            'code' => 'posted_currency_mismatch',
            'entityId' => $this->entityId,
            'expectedCurrency' => $this->expectedCurrency,
            'currencies' => $this->currencies,
            'from' => $this->from,
            'through' => $this->through,
            'accountId' => $this->accountId,
        ];
    }
}
