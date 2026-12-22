<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\PostedCashMovements;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @phpstan-import-type Movement from PostedCashMovements */
final class PostedCashMovementsController
{
    public function __construct(private readonly FinanceEntities $entities, private readonly PostedCashMovements $report, private readonly FiscalCalendar $calendar) {}

    public function show(Request $request, Organization $organization): JsonResponse
    {
        return response()->json($this->movements($request, $organization), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request, Organization $organization): StreamedResponse
    {
        $report = $this->movements($request, $organization);
        $filename = sprintf('posted-cash-movements-entity-%d-%s-to-%s.csv', $report['entityId'], $report['from'], $report['through']);

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Scope', 'Row type', 'Account code', 'Account name', 'Entity ID', 'Currency', 'From', 'Through', 'Gross inflow', 'Gross outflow', 'Net movement', 'Posted entries'], ',', '"', '');
            foreach ($this->csvRows($report) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return Movement */
    private function movements(Request $request, Organization $organization): array
    {
        abort_unless($request->attributes->get('active_membership') instanceof Membership, 404);
        $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
            'from' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
        ]);
        $entity = $this->entities->current($request, $organization);
        $today = now()->toDateString();
        $to = $request->string('to')->toString() ?: $today;
        if ($to > $today) {
            throw ValidationException::withMessages(['to' => __('The report end date cannot be in the future.')]);
        }
        $from = $request->string('from')->toString() ?: $this->calendar->reportStart($organization->id, $entity->id, $to, $entity->fiscalYearStartMonth);

        return $this->report->forEntity($organization->id, $entity->id, $from, $to);
    }

    /**
     * @param  Movement  $report
     * @return iterable<list<string>>
     */
    private function csvRows(array $report): iterable
    {
        $context = [(string) $report['entityId'], $report['currency'], $report['from'], $report['through']];
        $scope = 'Posted cash-account movements (non-statutory)';
        foreach (['total' => $report['total']] + $report['breakdown'] as $kind => $values) {
            yield [$scope, $kind, '', '', ...$context, $values['inflow'], $values['outflow'], $values['net'], (string) $values['entries']];
        }
        foreach ($report['accounts'] as $account) {
            yield [$scope, 'account', self::safeCell($account['code']), self::safeCell($account['name']), ...$context,
                $account['inflow'], $account['outflow'], $account['net'], (string) $account['entries']];
        }
    }

    private static function safeCell(string $text): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\r\n\t])/', $text) === 1 ? "'".$text : $text;
    }
}
