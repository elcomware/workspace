<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;

/**
 * Validates and imports monthly/quarterly KPI readings from CSV.
 * Expected columns: indicator (id or exact name), date (YYYY-MM-DD), value, note.
 */
final class ImportKpiMeasurementsCsv
{
    public function __construct(private readonly AuditTrail $audit, private readonly RecordManualIndicatorReading $readings) {}

    /** @return array{imported: int, skipped: int, errors: list<string>} */
    public function handle(Organization $organization, Membership $actor, string $csvContent): array
    {
        $indicators = Indicator::query()
            ->where('organization_id', $organization->id)
            ->get(['id', 'name']);

        $byId = [];
        $byName = [];
        foreach ($indicators as $ind) {
            $byId[(string) $ind->id] = $ind;
            $byName[mb_strtolower(trim($ind->name))] = $ind;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent)) ?: [];
        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($lines as $idx => $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line);
            $rowNo = $idx + 1;

            // Skip header row automatically.
            if ($idx === 0 && isset($cols[0]) && in_array(mb_strtolower(trim($cols[0])), ['indicator', 'kpi', 'id', 'name', 'indicator_id'], true)) {
                continue;
            }

            if (count($cols) < 3) {
                $skipped++;
                $errors[] = "Row {$rowNo}: expected at least 3 columns (indicator, date, value).";

                continue;
            }

            $key = trim((string) ($cols[0] ?? ''));
            $date = trim((string) ($cols[1] ?? ''));
            $valRaw = trim((string) ($cols[2] ?? ''));
            $note = trim((string) ($cols[3] ?? 'CSV import'));

            $indicator = $byId[$key] ?? $byName[mb_strtolower($key)] ?? null;
            if (! $indicator instanceof Indicator) {
                $skipped++;
                $errors[] = "Row {$rowNo}: unknown indicator \"{$key}\".";

                continue;
            }

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date)) {
                $skipped++;
                $errors[] = "Row {$rowNo}: invalid date \"{$date}\" (use YYYY-MM-DD).";

                continue;
            }

            if ($date > now()->toDateString()) {
                $skipped++;
                $errors[] = "Row {$rowNo}: date \"{$date}\" cannot be in the future.";

                continue;
            }

            if (! is_numeric($valRaw)) {
                $skipped++;
                $errors[] = "Row {$rowNo}: invalid numeric value \"{$valRaw}\".";

                continue;
            }

            try {
                $this->readings->handle($organization, $actor, $indicator->id, $date, number_format((float) $valRaw, 6, '.', ''), $note !== '' ? mb_substr($note, 0, 1000) : 'CSV import', scope: 'csv');
            } catch (ValidationException $exception) {
                $skipped++;
                $errors[] = "Row {$rowNo}: ".$exception->getMessage();

                continue;
            }
            $imported++;
        }

        if ($imported > 0) {
            $this->audit->record($organization, $actor, 'strategy.kpi.csv_imported', 'organization', $organization->id, [
                'imported' => $imported,
                'skipped' => $skipped,
            ]);
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 10)];
    }
}
