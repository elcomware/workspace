<?php

namespace App\Support\Numbering;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Reads and changes the numbering rules (schemes) of one organisation. Holds no state.
 */
final class NumberingSchemes
{
    /** @return array{label: string, pattern: string, reset: string, per_entity: bool, scope_label: string|null, source?: array{table: string, column: string, date: string, backfill: bool}} */
    public function definition(string $documentType): array
    {
        $raw = config('numbering.types.'.$documentType);
        if (! is_array($raw)) {
            throw new InvalidArgumentException("Unknown reference type {$documentType}.");
        }

        $definition = [
            'label' => is_string($raw['label'] ?? null) ? $raw['label'] : $documentType,
            'pattern' => is_string($raw['pattern'] ?? null) ? $raw['pattern'] : '{SEQ:4}',
            'reset' => is_string($raw['reset'] ?? null) ? $raw['reset'] : 'never',
            'per_entity' => ($raw['per_entity'] ?? false) === true,
            'scope_label' => is_string($raw['scope_label'] ?? null) ? $raw['scope_label'] : null,
        ];

        $source = $raw['source'] ?? null;
        if (is_array($source) && is_string($source['table'] ?? null) && is_string($source['column'] ?? null)) {
            $definition['source'] = [
                'table' => $source['table'],
                'column' => $source['column'],
                'date' => is_string($source['date'] ?? null) ? $source['date'] : 'created_at',
                'backfill' => ($source['backfill'] ?? false) === true,
            ];
        }

        return $definition;
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys((array) config('numbering.types'));
    }

    /** Creates the default rule for every type this organisation does not have yet. Safe to run twice. */
    public function ensureDefaults(int $organizationId): void
    {
        $existing = DB::table('numbering_schemes')
            ->where('organization_id', $organizationId)
            ->whereNull('legal_entity_id')
            ->pluck('document_type')
            ->all();

        foreach ($this->types() as $type) {
            if (! in_array($type, $existing, true)) {
                $this->insertDefault($organizationId, $type);
            }
        }
    }

    public function ensureType(int $organizationId, string $documentType): void
    {
        $this->definition($documentType);
        $exists = DB::table('numbering_schemes')
            ->where('organization_id', $organizationId)
            ->where('document_type', $documentType)
            ->whereNull('legal_entity_id')
            ->exists();

        if (! $exists) {
            $this->insertDefault($organizationId, $documentType);
        }
    }

    public function find(int $organizationId, string $documentType, ?int $legalEntityId): ?NumberingScheme
    {
        $row = DB::table('numbering_schemes')
            ->where('organization_id', $organizationId)
            ->where('document_type', $documentType)
            ->when($legalEntityId === null, fn ($q) => $q->whereNull('legal_entity_id'), fn ($q) => $q->where('legal_entity_id', $legalEntityId))
            ->first(['id', 'pattern', 'reset', 'start_at', 'legal_entity_id', 'active']);

        if ($row === null) {
            return null;
        }

        return new NumberingScheme(
            id: (int) $row->id,
            pattern: (string) $row->pattern,
            reset: (string) $row->reset,
            startAt: (int) $row->start_at,
            legalEntityId: $row->legal_entity_id !== null ? (int) $row->legal_entity_id : null,
            active: (bool) $row->active,
        );
    }

    /**
     * Saves a rule for a type, for the whole organisation (null) or one legal entity.
     * New records use it from now on; references already given never change.
     */
    public function save(int $organizationId, string $documentType, ?int $legalEntityId, string $pattern, string $reset, int $startAt): void
    {
        $definition = $this->definition($documentType);
        $pattern = trim($pattern);

        if ($legalEntityId !== null && ! $definition['per_entity']) {
            throw ValidationException::withMessages(['legal_entity_id' => __('This record type is numbered for the whole organisation.')]);
        }
        $problem = NumberPattern::validate($pattern, $reset);
        if ($problem !== null) {
            throw ValidationException::withMessages(['pattern' => $problem]);
        }
        if ($documentType === 'support_ticket' && NumberPattern::usesScope($pattern)) {
            throw ValidationException::withMessages(['pattern' => __('Choose a support numbering pattern without a scope.')]);
        }
        if ($startAt < 1 || $startAt > 99999999) {
            throw ValidationException::withMessages(['start_at' => __('Enter a starting number of 1 or more.')]);
        }
        if ($legalEntityId !== null) {
            $owned = DB::table('legal_entities')->where('organization_id', $organizationId)->where('id', $legalEntityId)->exists();
            if (! $owned) {
                throw ValidationException::withMessages(['legal_entity_id' => __('Choose one of your legal entities.')]);
            }
        }

        DB::transaction(function () use ($organizationId, $documentType, $legalEntityId, $pattern, $reset, $startAt): void {
            $scheme = $this->find($organizationId, $documentType, $legalEntityId);

            if ($scheme === null) {
                DB::table('numbering_schemes')->insert([
                    'organization_id' => $organizationId,
                    'document_type' => $documentType,
                    'legal_entity_id' => $legalEntityId,
                    'pattern' => $pattern,
                    'reset' => $reset,
                    'start_at' => $startAt,
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return;
            }

            $used = DB::table('numbering_counters')->where('scheme_id', $scheme->id)->where('last_value', '>=', $scheme->startAt)->exists();
            if ($used && (int) $scheme->startAt !== $startAt) {
                throw ValidationException::withMessages(['start_at' => __('The starting number cannot change once a number has been used.')]);
            }

            DB::table('numbering_schemes')->where('id', $scheme->id)->update([
                'pattern' => $pattern,
                'reset' => $reset,
                'start_at' => $startAt,
                'active' => true,
                'updated_at' => now(),
            ]);
        });
    }

    /** Puts the ready-made rule back, or removes an entity's own rule. Existing references stay. */
    public function restoreDefault(int $organizationId, string $documentType, ?int $legalEntityId): void
    {
        $definition = $this->definition($documentType);

        DB::transaction(function () use ($organizationId, $documentType, $legalEntityId, $definition): void {
            $scheme = $this->find($organizationId, $documentType, $legalEntityId);
            if ($scheme === null) {
                return;
            }
            if ($legalEntityId !== null) {
                $hasCounters = DB::table('numbering_counters')->where('scheme_id', $scheme->id)->exists();
                if ($hasCounters) {
                    DB::table('numbering_schemes')->where('id', $scheme->id)->update(['active' => false, 'updated_at' => now()]);

                    return;
                }
                DB::table('numbering_schemes')->where('id', $scheme->id)->delete();

                return;
            }

            DB::table('numbering_schemes')->where('id', $scheme->id)->update([
                'pattern' => $definition['pattern'],
                'reset' => $definition['reset'],
                'updated_at' => now(),
            ]);
        });
    }

    private function insertDefault(int $organizationId, string $documentType): void
    {
        $definition = $this->definition($documentType);

        DB::table('numbering_schemes')->insertOrIgnore([
            'organization_id' => $organizationId,
            'document_type' => $documentType,
            'legal_entity_id' => null,
            'pattern' => $definition['pattern'],
            'reset' => $definition['reset'],
            'start_at' => 1,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
