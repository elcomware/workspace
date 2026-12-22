<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\ManagementProfitAndLoss;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @phpstan-import-type Statement from ManagementProfitAndLoss */
final class ManagementProfitAndLossController
{
    public function __construct(
        private readonly FinanceEntities $entities,
        private readonly ManagementProfitAndLoss $report,
        private readonly FiscalCalendar $calendar,
    ) {}

    public function show(Request $request, Organization $organization): JsonResponse
    {
        return response()->json($this->statement($request, $organization), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request, Organization $organization): StreamedResponse
    {
        $statement = $this->statement($request, $organization);
        $filename = sprintf(
            'management-profit-and-loss-entity-%d-%s-to-%s.csv',
            $statement['entity']['id'], $statement['period']['from'], $statement['period']['to'],
        );

        return response()->streamDownload(function () use ($statement): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Line', 'Group', 'Account', 'Name', 'Entity ID', 'Entity name', 'Currency', 'From', 'To', 'Prior from', 'Prior to', 'Current', 'Prior', 'Variance'], ',', '"', '');
            foreach ($this->csvRows($statement) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return Statement */
    private function statement(Request $request, Organization $organization): array
    {
        // Same active-member reader boundary as the existing ledger exports.
        abort_unless($request->attributes->get('active_membership') instanceof Membership, 404);
        $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
            'from' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
            'as_at' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
        ]);
        $entity = $this->entities->current($request, $organization);
        $today = now()->toDateString();
        $to = $request->string('to')->toString();
        $asAt = $request->string('as_at')->toString();
        if ($to !== '' && $asAt !== '' && $to !== $asAt) {
            throw ValidationException::withMessages(['as_at' => __('The report end date and as-at date must match.')]);
        }
        $to = $to ?: ($asAt ?: $today);
        if ($to > $today) {
            throw ValidationException::withMessages([$asAt !== '' && ! $request->has('to') ? 'as_at' : 'to' => __('The report end date cannot be in the future.')]);
        }
        $from = $request->string('from')->toString() ?: $this->calendar->reportStart($organization->id, $entity->id, $to, $entity->fiscalYearStartMonth);
        if ($from > $to || $from < '0002-01-01') {
            throw ValidationException::withMessages(['from' => __('Choose a valid report start date on or before the end date.')]);
        }

        return $this->report->forEntity($organization->id, $entity, $from, $to);
    }

    /**
     * @param  Statement  $statement
     * @return iterable<list<string>>
     */
    private function csvRows(array $statement): iterable
    {
        $context = [
            (string) $statement['entity']['id'], self::safeCell($statement['entity']['name']), $statement['entity']['currency'],
            $statement['period']['from'], $statement['period']['to'], $statement['prior']['from'], $statement['prior']['to'],
        ];
        foreach ($statement['groups'] as $group => $rows) {
            foreach ($rows as $row) {
                yield ['account', $group, self::safeCell($row['code']), self::safeCell($row['name']), ...$context, $row['current'], $row['prior'], $row['variance']];
            }
        }
        foreach ($statement['totals'] as $group => $total) {
            yield [$group === 'result' ? 'result' : 'subtotal', $group, '', '', ...$context, $total['current'], $total['prior'], $total['variance']];
        }
    }

    /** Only user-controlled label cells need spreadsheet formula neutralisation. */
    private static function safeCell(string $text): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\r\n\t])/', $text) === 1 ? "'".$text : $text;
    }
}
