<?php

namespace App\Support\Numbering;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Numbering\SchemeSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Hands out reference numbers from per-rule counters.
 *
 * The counter row is locked (`lockForUpdate`) inside the caller's transaction, so two people saving
 * at the same moment never get the same number, and a save that fails gives its number back.
 * Holds no request data: safe to keep in memory between requests.
 */
final class DatabaseReferenceNumbers implements ReferenceNumbers
{
    /** @var array<string, bool> which source columns exist (a fact about the schema, not about a request) */
    private array $sourceExists = [];

    public function __construct(private readonly NumberingSchemes $schemes, private readonly FiscalReferenceCalendar $calendar) {}

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public function usedProjectScopes(int $organizationId, array $scopes): array
    {
        return array_values(DB::table('numbering_counters as c')->join('numbering_schemes as s', function ($join): void {
            $join->on('s.id', '=', 'c.scheme_id')->on('s.organization_id', '=', 'c.organization_id');
        })->where('c.organization_id', $organizationId)->where('s.document_type', 'project')->where('c.scope_key', '<>', '')->whereIn('c.scope_key', $scopes)->distinct()->pluck('c.scope_key')->map(static fn ($scope): string => (string) $scope)->all());
    }

    public function next(int $organizationId, string $documentType, string $date, ?int $legalEntityId = null, string $scope = ''): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Reference numbers must be taken inside the transaction that saves the record.');
        }

        $context = $this->context($organizationId, $documentType, $date, $legalEntityId, $scope);

        DB::table('numbering_counters')->insertOrIgnore([
            'organization_id' => $organizationId,
            'scheme_id' => $context['scheme']->id,
            'period_key' => $context['period'],
            'scope_key' => $context['scope'],
            'last_value' => max(0, $context['scheme']->startAt - 1),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = DB::table('numbering_counters')
            ->where('scheme_id', $context['scheme']->id)
            ->where('period_key', $context['period'])
            ->where('scope_key', $context['scope'])
            ->lockForUpdate()
            ->first(['id', 'last_value']);

        $value = (int) $counter?->last_value;
        do {
            $value++;
            $number = $this->render($context, $value);
        } while ($this->alreadyIssued($organizationId, $documentType, $number));

        DB::table('numbering_counters')->where('id', $counter?->id)->update(['last_value' => $value, 'updated_at' => now()]);

        return $number;
    }

    public function preview(int $organizationId, string $documentType, string $date, ?int $legalEntityId = null, string $scope = ''): string
    {
        $context = $this->context($organizationId, $documentType, $date, $legalEntityId, $scope, false);

        $last = DB::table('numbering_counters')
            ->where('scheme_id', $context['scheme']->id)
            ->where('period_key', $context['period'])
            ->where('scope_key', $context['scope'])
            ->value('last_value');

        $value = max((int) $last, $context['scheme']->startAt - 1);
        do {
            $value++;
            $number = $this->render($context, $value);
        } while ($this->alreadyIssued($organizationId, $documentType, $number));

        return $number;
    }

    public function schemes(int $organizationId): array
    {
        $this->schemes->ensureDefaults($organizationId);

        $rows = DB::table('numbering_schemes')
            ->leftJoin('legal_entities', function ($join): void {
                $join->on('legal_entities.organization_id', '=', 'numbering_schemes.organization_id')
                    ->on('legal_entities.id', '=', 'numbering_schemes.legal_entity_id');
            })
            ->where('numbering_schemes.organization_id', $organizationId)
            ->where('numbering_schemes.active', true)
            ->get(['numbering_schemes.id', 'numbering_schemes.document_type', 'numbering_schemes.legal_entity_id', 'numbering_schemes.pattern', 'numbering_schemes.reset', 'numbering_schemes.start_at', 'legal_entities.name as entity_name']);

        $entities = DB::table('legal_entities')->where('organization_id', $organizationId)->where('status', 'active')->get(['id', 'code', 'fiscal_year_start_month', 'is_primary']);
        $primary = $entities->firstWhere('is_primary', true);

        /** @var array<string, int> $counters */
        $counters = [];
        foreach (DB::table('numbering_counters')->where('organization_id', $organizationId)->get(['scheme_id', 'period_key', 'scope_key', 'last_value']) as $counter) {
            $counters[$counter->scheme_id.'|'.$counter->period_key.'|'.$counter->scope_key] = (int) $counter->last_value;
        }

        $order = array_flip($this->schemes->types());
        $summaries = [];
        $now = CarbonImmutable::now()->startOfDay();
        $calendarSamples = [];

        foreach ($rows as $row) {
            if (! isset($order[$row->document_type])) {
                continue;
            }
            $definition = $this->schemes->definition($row->document_type);
            $entityId = $row->legal_entity_id !== null ? (int) $row->legal_entity_id : null;
            $entity = $entityId !== null ? $entities->firstWhere('id', $entityId) : $primary;
            $code = (string) ($entity->code ?? '');
            $month = (int) ($entity->fiscal_year_start_month ?? 1);
            $calendarEntity = $entity === null ? null : (int) $entity->id;
            $requiresFiscal = NumberPattern::needsFiscalCalendar($row->pattern, $row->reset);
            $samples = $calendarSamples[$calendarEntity ?? 0] ??= $this->calendar->samples($organizationId, $calendarEntity, $month, $now);
            $scope = $definition['scope_label'] !== null ? 'ABC' : '';
            if ($row->document_type === 'project' && ! NumberPattern::usesScope($row->pattern)) {
                $scope = '';
            }

            $sequence = static function (CarbonImmutable $when, ?int $fiscalYear) use ($row, $counters, $scope, $requiresFiscal): ?int {
                if ($requiresFiscal && $fiscalYear === null) {
                    return null;
                }
                $key = $row->id.'|'.NumberPattern::periodKey($row->reset, $when, $fiscalYear ?? $when->year).'|'.$scope;

                return max($counters[$key] ?? 0, (int) $row->start_at - 1) + 1;
            };
            $sample = static function (array $date) use ($sequence): array {
                return ['date' => $date['date']->toDateString(), 'year' => $date['year'], 'sequence' => $sequence($date['date'], $date['year'])];
            };
            $upcoming = static function (?array $date) use ($row, $sequence, $code, $scope): string {
                $count = $date === null ? null : $sequence($date['date'], $date['year']);

                return $date === null || $count === null ? '—'
                    : NumberPattern::expand($row->pattern, $count, $date['date'], $date['year'] ?? $date['date']->year, $code, $scope);
            };
            $next = $row->reset === 'fiscal_year' ? $samples['fiscal'] : $samples['calendar'];
            $preview = [
                'today' => $sample($samples['today']),
                'calendar' => $sample($samples['calendar']),
                'fiscal' => $samples['fiscal'] === null ? null : $sample($samples['fiscal']),
            ];

            $isUsed = false;
            foreach ($counters as $key => $last) {
                if (str_starts_with($key, $row->id.'|') && $last >= (int) $row->start_at) {
                    $isUsed = true;
                    break;
                }
            }

            $summaries[] = new SchemeSummary(
                id: (int) $row->id,
                documentType: $row->document_type,
                label: $definition['label'],
                pattern: $row->pattern,
                reset: $row->reset,
                startAt: (int) $row->start_at,
                legalEntityId: $entityId,
                legalEntityName: $row->entity_name,
                perEntity: $definition['per_entity'],
                scopeLabel: $definition['scope_label'],
                nextNumber: $upcoming($samples['today']),
                nextSequence: $preview['today']['sequence'] ?? (int) $row->start_at,
                nextYearNumber: $upcoming($next),
                used: $isUsed,
                isDefault: $entityId === null && $row->pattern === $definition['pattern'] && $row->reset === $definition['reset'],
                samples: $preview,
            );
        }

        usort($summaries, static fn (SchemeSummary $a, SchemeSummary $b): int => [$order[$a->documentType], $a->legalEntityName ?? ''] <=> [$order[$b->documentType], $b->legalEntityName ?? '']);

        return $summaries;
    }

    /**
     * Resolves the rule, the period and the values behind every part of the pattern.
     *
     * @return array{scheme: NumberingScheme, date: CarbonImmutable, fiscal_year: int, entity_code: string, period: string, scope: string}
     */
    private function context(int $organizationId, string $documentType, string $date, ?int $legalEntityId, string $scope, bool $allocate = true): array
    {
        $definition = $this->schemes->definition($documentType);
        $own = $legalEntityId !== null && $definition['per_entity']
            ? $this->schemes->find($organizationId, $documentType, $legalEntityId)
            : null;
        if ($own !== null && ! $own->active) {
            $own = null;
        }

        $default = $this->schemes->find($organizationId, $documentType, null);
        $scheme = $own ?? $default ?? new NumberingScheme(0, $definition['pattern'], $definition['reset'], 1, null, true);
        $context = $this->schemeContext($organizationId, $documentType, $date, $legalEntityId, $scope, $allocate, $scheme);
        if ($default !== null) {
            return $context;
        }

        // Lazy bootstrap is allowed only for valid requests. Reread the persisted rule in
        // case another writer supplied it, and roll back this insert if revalidation fails.
        return DB::transaction(function () use ($context, $own, $scheme, $organizationId, $documentType, $date, $legalEntityId, $scope, $allocate): array {
            $this->schemes->ensureType($organizationId, $documentType);
            if ($own !== null) {
                return $context;
            }
            $stored = $this->schemes->find($organizationId, $documentType, null);
            if ($stored === null) {
                throw new InvalidArgumentException("No numbering rule for {$documentType}.");
            }
            if ($stored->pattern !== $scheme->pattern || $stored->reset !== $scheme->reset) {
                return $this->schemeContext($organizationId, $documentType, $date, $legalEntityId, $scope, $allocate, $stored);
            }

            return [...$context, 'scheme' => $stored];
        });
    }

    /** @return array{scheme: NumberingScheme, date: CarbonImmutable, fiscal_year: int, entity_code: string, period: string, scope: string} */
    private function schemeContext(int $organizationId, string $documentType, string $date, ?int $legalEntityId, string $scope, bool $allocate, NumberingScheme $scheme): array
    {
        $when = CarbonImmutable::parse($date)->startOfDay();
        $requiresFiscal = NumberPattern::needsFiscalCalendar($scheme->pattern, $scheme->reset);
        $entity = $this->entity($organizationId, $legalEntityId, $requiresFiscal && $allocate);
        if (($legalEntityId !== null && $entity === null) || ($requiresFiscal && ($entity === null || $entity['status'] !== 'active'))) {
            throw ValidationException::withMessages(['legal_entity_id' => __('Choose an active legal entity for a fiscal reference.')]);
        }
        $fiscalYear = $when->year;
        if ($requiresFiscal) {
            $window = $this->calendar->window($organizationId, $entity['id'], $when, $entity['fiscal_month']);
            if ($window === null) {
                throw ValidationException::withMessages(['date' => __('No accounting year is recorded for this reference date.')]);
            }
            $fiscalYear = FiscalReferenceCalendar::label($window);
        }

        $scope = trim($scope);
        $usesScope = NumberPattern::usesScope($scheme->pattern);
        if ($documentType === 'project' && ! $usesScope) {
            // An unscoped project pattern uses one common sequence, regardless of client.
            $scope = '';
        }
        if ($usesScope && $scope === '') {
            throw new MissingNumberingScope("A scope value is needed to number {$documentType}.");
        }

        return [
            'scheme' => $scheme,
            'date' => $when,
            'fiscal_year' => $fiscalYear,
            'entity_code' => $entity['code'] ?? '',
            'period' => NumberPattern::periodKey($scheme->reset, $when, $fiscalYear),
            'scope' => substr($scope, 0, 40),
        ];
    }

    /** @param  array{scheme: NumberingScheme, date: CarbonImmutable, fiscal_year: int, entity_code: string, scope: string}  $context */
    private function render(array $context, int $value): string
    {
        return NumberPattern::expand($context['scheme']->pattern, $value, $context['date'], $context['fiscal_year'], $context['entity_code'], $context['scope']);
    }

    /** @return array{id:int,code:string,fiscal_month:int,status:string}|null */
    private function entity(int $organizationId, ?int $legalEntityId, bool $lock): ?array
    {
        $query = DB::table('legal_entities')->where('organization_id', $organizationId);
        $query = $legalEntityId !== null ? $query->where('id', $legalEntityId) : $query->where('is_primary', true);
        if ($lock) {
            $query->lockForUpdate();
        }
        $row = $query->first(['id', 'code', 'fiscal_year_start_month', 'status']);
        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row->id, 'code' => (string) ($row->code ?? ''),
            'fiscal_month' => (int) $row->fiscal_year_start_month, 'status' => (string) $row->status,
        ];
    }

    /** True when this exact number is already stored for this record type (for example after a pattern was changed back). */
    private function alreadyIssued(int $organizationId, string $documentType, string $number): bool
    {
        $source = $this->schemes->definition($documentType)['source'] ?? null;
        if ($source === null || ! $this->sourceExists($source['table'], $source['column'])) {
            return false;
        }

        return DB::table($source['table'])
            ->where('organization_id', $organizationId)
            ->where($source['column'], $number)
            ->exists();
    }

    private function sourceExists(string $table, string $column): bool
    {
        return $this->sourceExists[$table.'.'.$column] ??= Schema::hasTable($table) && Schema::hasColumn($table, $column);
    }
}
