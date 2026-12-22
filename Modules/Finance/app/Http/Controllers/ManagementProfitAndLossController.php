<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\AccountingYearNotRecorded;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\ManagementProfitAndLoss;
use Modules\Finance\Services\ReportCurrencyMismatch;
use Symfony\Component\HttpFoundation\Response;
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
        return response()->json($this->statement($request, $organization) + ['xlsxAvailable' => ManagementWorkbook::available()], headers: ['Cache-Control' => 'private, no-store']);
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

    public function exportWorkbook(Request $request, Organization $organization, ManagementWorkbook $workbook): Response
    {
        try {
            $statement = $this->statement($request, $organization);
        } catch (ValidationException $error) {
            return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        } catch (ReportCurrencyMismatch|InvalidLedgerRange|AccountingYearNotRecorded $error) {
            $response = $error->render($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }
        if (! ManagementWorkbook::available()) {
            return response(__('Workbook export is unavailable.'), 503, ['Cache-Control' => 'private, no-store']);
        }
        try {
            $rows = (function () use ($statement): iterable {
                yield ['Line', 'Group', 'Account', 'Name', 'Entity ID', 'Entity name', 'Currency', 'From', 'To', 'Prior from', 'Prior to', 'Current', 'Prior', 'Variance'];
                yield from $this->csvRows($statement, false);
            })();
            $path = $workbook->build($rows, 'Income statement');
        } catch (\RuntimeException $error) {
            report($error);

            return response(__('Workbook export is unavailable.'), 503, ['Cache-Control' => 'private, no-store']);
        }

        $download = response()->download($path, sprintf('management-profit-and-loss-entity-%d-%s-to-%s.xlsx', $statement['entity']['id'], $statement['period']['from'], $statement['period']['to']), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
        $download->headers->set('Cache-Control', 'private, no-store');

        return $download;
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
    private function csvRows(array $statement, bool $csv = true): iterable
    {
        $cell = static fn (string $value): string => $csv ? self::safeCell($value) : $value;
        $context = [
            (string) $statement['entity']['id'], $cell($statement['entity']['name']), $statement['entity']['currency'],
            $statement['period']['from'], $statement['period']['to'], $statement['prior']['from'], $statement['prior']['to'],
        ];
        foreach ($statement['groups'] as $group => $rows) {
            foreach ($rows as $row) {
                yield ['account', $group, $cell($row['code']), $cell($row['name']), ...$context, $row['current'], $row['prior'], $row['variance']];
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
