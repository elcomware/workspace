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

    public function __construct(private readonly NumberingSchemes $schemes) {}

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

        $entities = DB::table('legal_entities')->where('organization_id', $organizationId)->get(['id', 'code', 'fiscal_year_start_month', 'is_primary']);
        $primary = $entities->firstWhere('is_primary', true);

        /** @var array<string, int> $counters */
        $counters = [];
        foreach (DB::table('numbering_counters')->where('organization_id', $organizationId)->get(['scheme_id', 'period_key', 'scope_key', 'last_value']) as $counter) {
            $counters[$counter->scheme_id.'|'.$counter->period_key.'|'.$counter->scope_key] = (int) $counter->last_value;
        }

        $order = array_flip($this->schemes->types());
        $summaries = [];
        $now = CarbonImmutable::now()->startOfDay();
        $nextYear = $now->addYear()->startOfYear();

        foreach ($rows as $row) {
            if (! isset($order[$row->document_type])) {
                continue;
            }
            $definition = $this->schemes->definition($row->document_type);
            $entityId = $row->legal_entity_id !== null ? (int) $row->legal_entity_id : null;
            $entity = ($entityId !== null ? $entities->firstWhere('id', $entityId) : null) ?? $primary;
            $code = (string) ($entity->code ?? '');
            $month = (int) ($entity->fiscal_year_start_month ?? 1);
            $scope = $definition['scope_label'] !== null ? 'ABC' : '';
            if ($row->document_type === 'project' && ! NumberPattern::usesScope($row->pattern)) {
                $scope = '';
            }

            $sequence = function (CarbonImmutable $when) use ($row, $counters, $month, $scope): int {
                $fiscalYear = NumberPattern::fiscalYear($when, $month);
                $key = $row->id.'|'.NumberPattern::periodKey($row->reset, $when, $fiscalYear).'|'.$scope;

                return max($counters[$key] ?? 0, (int) $row->start_at - 1) + 1;
            };
            $upcoming = fn (CarbonImmutable $when): string => NumberPattern::expand($row->pattern, $sequence($when), $when, NumberPattern::fiscalYear($when, $month), $code, $scope);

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
                nextNumber: $upcoming($now),
                nextSequence: $sequence($now),
                nextYearNumber: $upcoming($nextYear),
                used: $isUsed,
                isDefault: $entityId === null && $row->pattern === $definition['pattern'] && $row->reset === $definition['reset'],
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
    private function context(int $organizationId, string $documentType, string $date, ?int $legalEntityId, string $scope, bool $createMissing = true): array
    {
        $definition = $this->schemes->definition($documentType);
        $this->schemes->ensureType($organizationId, $documentType);

        $scheme = null;
        if ($legalEntityId !== null && $definition['per_entity']) {
            $own = $this->schemes->find($organizationId, $documentType, $legalEntityId);
            $scheme = $own !== null && $own->active ? $own : null;
        }
        $scheme ??= $this->schemes->find($organizationId, $documentType, null);
        if ($scheme === null) {
            throw new InvalidArgumentException("No numbering rule for {$documentType}.");
        }

        $when = CarbonImmutable::parse($date)->startOfDay();
        $entity = $this->entity($organizationId, $legalEntityId);
        $fiscalYear = NumberPattern::fiscalYear($when, $entity['fiscal_month']);

        $scope = trim($scope);
        $usesScope = NumberPattern::usesScope($scheme->pattern);
        if ($documentType === 'project' && ! $usesScope) {
            // An unscoped project pattern uses one common sequence, regardless of client.
            $scope = '';
        }
        if ($usesScope && $scope === '') {
            if ($documentType === 'project') {
                throw ValidationException::withMessages(['account_id' => __('Set the client short code in the client settings.')]);
            }
            if ($documentType === 'support_ticket') {
                throw ValidationException::withMessages(['reference' => __('Choose a support numbering pattern without a scope.')]);
            }
            throw new InvalidArgumentException("A scope value is needed to number {$documentType}.");
        }

        return [
            'scheme' => $scheme,
            'date' => $when,
            'fiscal_year' => $fiscalYear,
            'entity_code' => $entity['code'],
            'period' => NumberPattern::periodKey($scheme->reset, $when, $fiscalYear),
            'scope' => substr($scope, 0, 40),
        ];
    }

    /** @param  array{scheme: NumberingScheme, date: CarbonImmutable, fiscal_year: int, entity_code: string, scope: string}  $context */
    private function render(array $context, int $value): string
    {
        return NumberPattern::expand($context['scheme']->pattern, $value, $context['date'], $context['fiscal_year'], $context['entity_code'], $context['scope']);
    }

    /** @return array{code: string, fiscal_month: int} the given entity, or the primary one, or neutral values */
    private function entity(int $organizationId, ?int $legalEntityId): array
    {
        $query = DB::table('legal_entities')->where('organization_id', $organizationId);
        $row = $legalEntityId !== null
            ? $query->where('id', $legalEntityId)->first(['code', 'fiscal_year_start_month'])
            : $query->where('is_primary', true)->first(['code', 'fiscal_year_start_month']);

        return [
            'code' => (string) ($row->code ?? ''),
            'fiscal_month' => (int) ($row->fiscal_year_start_month ?? 1),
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
