<?php

namespace Modules\Finance\Services;

use DateTimeImmutable;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidLedgerRange extends RuntimeException
{
    public function __construct(
        public readonly int $entityId,
        public readonly ?int $accountId,
        public readonly string $from,
        public readonly string $through,
    ) {
        parent::__construct(__('Choose a valid start and end date, with the start no later than the end.'));
    }

    public static function check(int $entityId, ?int $accountId, string $from, string $through): void
    {
        if (! self::validDate($from) || ! self::validDate($through) || $from > $through) {
            throw new self($entityId, $accountId, $from, $through);
        }
    }

    public static function input(mixed $value): string
    {
        // Keep only bounded, date-shaped input for safe display and correction.
        return is_string($value) && preg_match('/^[0-9-]{0,32}$/D', $value) === 1 ? $value : '';
    }

    public static function validDate(string $day): bool
    {
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $day) !== 1 || str_starts_with($day, '0000-')) {
            return false;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $parsed !== false && $parsed->format('Y-m-d') === $day;
    }

    /** @return array{code: 'invalid_ledger_range', entityId: int, accountId: ?int, from: string, through: string} */
    public function state(): array
    {
        return [
            'code' => 'invalid_ledger_range',
            'entityId' => $this->entityId,
            'accountId' => $this->accountId,
            'from' => $this->from,
            'through' => $this->through,
        ];
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'reportIssue' => $this->state()], 422);
        }

        return response($this->getMessage(), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
