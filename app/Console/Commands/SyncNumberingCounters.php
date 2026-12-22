<?php

namespace App\Console\Commands;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Support\Numbering\ClientShortCode;
use App\Support\Numbering\NumberingSchemes;
use App\Support\Numbering\NumberPattern;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('numbering:sync-counters {--organization= : Only this organisation id} {--type= : Only this record type} {--dry-run : Show what would change without saving}')]
#[Description('Makes every numbering counter continue after the references that already exist. Safe to run twice.')]
final class SyncNumberingCounters extends Command
{
    public function handle(NumberingSchemes $schemes, ReferenceNumbers $numbers): int
    {
        $dry = (bool) $this->option('dry-run');
        $onlyType = $this->option('type');
        if ($onlyType !== null && ! in_array($onlyType, $schemes->types(), true)) {
            $this->error('Unknown record type.');

            return self::FAILURE;
        }
        $organizationOption = $this->option('organization');
        // Giving old tickets references is an explicit scoped operation, never a side effect of a routine counter sync.
        if ($onlyType === 'support_ticket' && $organizationOption !== null
            && (! is_scalar($organizationOption) || ! ctype_digit((string) $organizationOption) || (int) $organizationOption < 1
                || ! DB::table('organizations')->where('id', (int) $organizationOption)->exists())) {
            $this->error('Choose an existing organisation for support reference backfill.');

            return self::FAILURE;
        }
        $supportBackfill = $onlyType === 'support_ticket' && $organizationOption !== null;
        $organizations = DB::table('organizations')
            ->when($organizationOption, fn ($q, $id) => $q->where('id', (int) $id))
            ->orderBy('id')
            ->pluck('id');

        foreach ($organizations as $organizationId) {
            $organizationId = (int) $organizationId;
            if (! $dry && $onlyType === null) {
                $schemes->ensureDefaults($organizationId);
            }
            $this->components->info("Organisation {$organizationId}");
            if (! $dry && $onlyType === null) {
                $this->giveEntitiesTheirCode($organizationId);
            }

            foreach ($schemes->types() as $type) {
                if ($onlyType !== null && $onlyType !== $type) {
                    continue;
                }
                if (! $dry && $onlyType !== null) {
                    $schemes->ensureType($organizationId, $type);
                }
                $definition = $schemes->definition($type);
                $source = $definition['source'] ?? null;
                if ($source === null || ! Schema::hasTable($source['table']) || ! Schema::hasColumn($source['table'], $source['column'])) {
                    continue;
                }
                $scheme = $schemes->find($organizationId, $type, null);
                if ($scheme === null) {
                    continue;
                }

                if ($supportBackfill && $type === 'support_ticket' && NumberPattern::usesScope($scheme->pattern)) {
                    $this->error(__('Choose a support numbering pattern without a scope.'));

                    return self::FAILURE;
                }
                if ($source['backfill'] && ($type !== 'support_ticket' || $supportBackfill)) {
                    if ($dry) {
                        $missing = DB::table($source['table'])->where('organization_id', $organizationId)->whereNull($source['column'])->count();
                        $this->line(sprintf('  %-16s %d missing reference(s) would be assigned', $type, $missing));
                    } else {
                        DB::transaction(fn () => $this->backfill($numbers, $organizationId, $type, $source));
                    }
                }

                $highest = $this->highestPerCounter($organizationId, $source, $scheme->pattern, $scheme->reset);
                $changed = 0;
                foreach ($highest as $counterKey => $value) {
                    [$period, $scope] = explode("\u{1F}", $counterKey);
                    $changed += $this->raise($dry, $organizationId, $scheme->id, $period, $scope, $value, $scheme->startAt) ? 1 : 0;
                }
                $this->line(sprintf('  %-16s %d counter(s) found, %d %s', $type, count($highest), $changed, $dry ? 'would change' : 'raised'));
            }
        }

        return self::SUCCESS;
    }

    /** Legal entities made before codes existed (or by a seeder that skips model events) get country + running number, e.g. TG1. */
    private function giveEntitiesTheirCode(int $organizationId): void
    {
        if (! Schema::hasColumn('legal_entities', 'code')) {
            return;
        }
        $counts = [];
        foreach (DB::table('legal_entities')->where('organization_id', $organizationId)->whereNotNull('code')->pluck('code') as $code) {
            if (preg_match('/^([A-Z]{2})(\d+)$/', (string) $code, $m) === 1) {
                $counts[$m[1]] = max($counts[$m[1]] ?? 0, (int) $m[2]);
            }
        }
        foreach (DB::table('legal_entities')->where('organization_id', $organizationId)->whereNull('code')->orderBy('id')->get(['id', 'country']) as $entity) {
            $country = strtoupper((string) $entity->country);
            $counts[$country] = ($counts[$country] ?? 0) + 1;
            DB::table('legal_entities')->where('id', $entity->id)->update(['code' => $country.$counts[$country]]);
        }
    }

    /**
     * Gives a number to old records that have none (payslips, pay runs, clients), oldest first.
     *
     * @param  array{table: string, column: string, date: string, backfill: bool}  $source
     */
    private function backfill(ReferenceNumbers $numbers, int $organizationId, string $type, array $source): void
    {
        $query = DB::table($source['table'])
            ->where('organization_id', $organizationId)
            ->whereNull($source['column'])
            ->orderBy($source['date'])
            ->orderBy('id');
        if ($type === 'support_ticket') {
            $query->lockForUpdate();
        }
        $rows = $query->get(['id', $source['date'].' as moment']);

        foreach ($rows as $row) {
            $date = substr((string) $row->moment, 0, 10);
            DB::table($source['table'])->where('organization_id', $organizationId)->where('id', $row->id)->whereNull($source['column'])->update([
                $source['column'] => $numbers->next($organizationId, $type, $date),
            ]);
        }

        if ($type === 'client' && Schema::hasColumn('accounts', 'short_code')) {
            $taken = DB::table('accounts')->where('organization_id', $organizationId)->whereNotNull('short_code')->pluck('short_code')->all();
            foreach (DB::table('accounts')->where('organization_id', $organizationId)->whereNull('short_code')->orderBy('id')->get(['id', 'name']) as $account) {
                $code = ClientShortCode::suggest((string) $account->name, $taken);
                $taken[] = $code;
                DB::table('accounts')->where('id', $account->id)->update(['short_code' => $code]);
            }
        }
    }

    /**
     * @param  array{table: string, column: string, date: string, backfill: bool}  $source
     * @return array<string, int> the highest sequence found, per "period + scope"
     */
    private function highestPerCounter(int $organizationId, array $source, string $pattern, string $reset): array
    {
        $highest = [];
        $references = DB::table($source['table'])
            ->where('organization_id', $organizationId)
            ->whereNotNull($source['column'])
            ->select($source['column'].' as reference')
            ->cursor();

        foreach ($references as $row) {
            $parts = NumberPattern::parse($pattern, $reset, (string) $row->reference);
            if ($parts === null) {
                continue;
            }
            $key = $parts['period']."\u{1F}".$parts['scope'];
            $highest[$key] = max($highest[$key] ?? 0, $parts['sequence']);
        }

        return $highest;
    }

    private function raise(bool $dry, int $organizationId, int $schemeId, string $period, string $scope, int $value, int $startAt): bool
    {
        $current = DB::table('numbering_counters')
            ->where('scheme_id', $schemeId)->where('period_key', $period)->where('scope_key', $scope)
            ->value('last_value');
        $target = max($value, $startAt - 1);

        if ($current !== null && (int) $current >= $target) {
            return false;
        }
        if ($dry) {
            return true;
        }

        $inserted = DB::table('numbering_counters')->insertOrIgnore([
            'organization_id' => $organizationId,
            'scheme_id' => $schemeId,
            'period_key' => $period,
            'scope_key' => substr($scope, 0, 40),
            'last_value' => $target,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted > 0) {
            return true;
        }

        // An allocator can advance the counter between our read and write. Never lower it.
        return DB::table('numbering_counters')
            ->where('scheme_id', $schemeId)->where('period_key', $period)->where('scope_key', substr($scope, 0, 40))
            ->where('last_value', '<', $target)
            ->update(['last_value' => $target, 'updated_at' => now()]) > 0;
    }
}
