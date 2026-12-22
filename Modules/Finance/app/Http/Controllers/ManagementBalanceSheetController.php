<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\ManagementBalanceSheet;
use Modules\Finance\Services\ReportCurrencyMismatch;
use Symfony\Component\HttpFoundation\Response;

/** @phpstan-import-type Statement from ManagementBalanceSheet */
final class ManagementBalanceSheetController
{
    public function __construct(
        private readonly FinanceEntities $entities,
        private readonly ManagementBalanceSheet $report,
    ) {}

    public function show(Request $request, Organization $organization): JsonResponse
    {
        try {
            return response()->json($this->statement($request, $organization) + ['xlsxAvailable' => ManagementWorkbook::available()], headers: ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            return $this->invalid($error);
        } catch (ReportCurrencyMismatch $error) {
            return response()->json(['message' => $error->getMessage(), 'reportIssue' => $error->state()], 409, ['Cache-Control' => 'private, no-store']);
        }
    }

    public function export(Request $request, Organization $organization): Response
    {
        try {
            $statement = $this->statement($request, $organization);
        } catch (ValidationException $error) {
            return $request->expectsJson() ? $this->invalid($error) : response($error->getMessage(), 422, [
                'Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            ]);
        } catch (ReportCurrencyMismatch $error) {
            $response = $error->render($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        return response()->streamDownload(function () use ($statement): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Line', 'Group', 'Account', 'Name', 'Account ID', 'Entity ID', 'Entity name', 'Currency', 'As at', 'Prior as at', 'Current', 'Prior', 'Variance'], ',', '"', '');
            foreach ($this->csvRows($statement) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, sprintf('management-balance-sheet-entity-%d-%s.csv', $statement['entity']['id'], $statement['asAt']), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function exportWorkbook(Request $request, Organization $organization, ManagementWorkbook $workbook): Response
    {
        try {
            $statement = $this->statement($request, $organization);
        } catch (ValidationException $error) {
            return $this->invalid($error);
        } catch (ReportCurrencyMismatch $error) {
            $response = $error->render($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }
        if (! ManagementWorkbook::available()) {
            return response(__('Workbook export is unavailable.'), 503, ['Cache-Control' => 'private, no-store']);
        }
        try {
            $rows = (function () use ($statement): iterable {
                yield ['Line', 'Group', 'Account', 'Name', 'Account ID', 'Entity ID', 'Entity name', 'Currency', 'As at', 'Prior as at', 'Current', 'Prior', 'Variance'];
                yield from $this->csvRows($statement, false);
            })();
            $path = $workbook->build($rows);
        } catch (\RuntimeException $error) {
            report($error);

            return response(__('Workbook export is unavailable.'), 503, ['Cache-Control' => 'private, no-store']);
        }

        $download = response()->download($path, sprintf('management-balance-sheet-entity-%d-%s.xlsx', $statement['entity']['id'], $statement['asAt']), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
        // Symfony's download helper initially marks BinaryFileResponse public.
        $download->headers->set('Cache-Control', 'private, no-store');

        return $download;
    }

    /** @return Statement */
    private function statement(Request $request, Organization $organization): array
    {
        abort_unless($request->attributes->get('active_membership') instanceof Membership, 404);
        $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);
        $entity = $this->entities->current($request, $organization);
        $asAt = $request->input('as_at', now()->toDateString());

        return $this->report->forEntity($organization->id, $entity, is_string($asAt) ? $asAt : '');
    }

    private function invalid(ValidationException $error): JsonResponse
    {
        return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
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
            $statement['asAt'], $statement['priorAsAt'],
        ];
        foreach ($statement['groups'] as $group => $rows) {
            foreach ($rows as $row) {
                yield ['account', $group, $cell($row['code'] ?? ''), $cell($row['name'] ?? ''), $row['id'] === null ? '' : (string) $row['id'], ...$context, $row['current'], $row['prior'], $row['variance']];
            }
        }
        foreach ($statement['totals'] as $group => $total) {
            yield ['total', $group, '', '', '', ...$context, $total['current'], $total['prior'], $total['variance']];
        }
        yield ['status', 'balanced', '', '', '', ...$context, $statement['balanced']['current'] ? 'yes' : 'no', $statement['balanced']['prior'] ? 'yes' : 'no', ''];
    }

    private static function safeCell(string $text): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\r\n\t])/', $text) === 1 ? "'".$text : $text;
    }
}
