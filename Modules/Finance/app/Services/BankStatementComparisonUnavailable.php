<?php

namespace Modules\Finance\Services;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class BankStatementComparisonUnavailable extends HttpException
{
    public const string REQUIRES_POSTGRESQL = 'requires_postgresql';

    public function __construct()
    {
        parent::__construct(409, __('Exact statement comparison requires PostgreSQL.'), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'state' => 'unavailable',
            'reason' => self::REQUIRES_POSTGRESQL,
            'message' => $this->getMessage(),
        ], $this->getStatusCode(), $this->getHeaders());
    }
}
