<?php

namespace Modules\Jurisdictions\Services\Contracts;

use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\PackAccount;
use App\Contracts\Jurisdictions\PackSummary;
use App\Contracts\Jurisdictions\TaxRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Models\JurisdictionPackAccount;
use Modules\Jurisdictions\Models\JurisdictionTaxRate;
use Modules\Jurisdictions\Services\JurisdictionCache;

final class DatabaseJurisdictionPacks implements JurisdictionPacks
{
    private const array SUMMARY_COLUMNS = ['code', 'kind', 'parent_code', 'name', 'country', 'currency', 'framework', 'status'];

    /** @var array<string, list<PackSummary>> */
    private array $chainMemo = [];

    public function countries(): array
    {
        $load = function (): array {
            return JurisdictionPack::query()
                ->where('kind', 'country')
                ->orderBy('name')
                ->get(self::SUMMARY_COLUMNS)
                ->map(fn (JurisdictionPack $pack): array => $this->summaryRow($pack))
                ->values()
                ->all();
        };
        $countries = DB::transactionLevel() > 0 ? $load() : Cache::remember(JurisdictionCache::COUNTRIES_KEY, 3600, $load);

        return array_values(array_map(fn (array $row): PackSummary => $this->summaryFromRow($row), $countries));
    }

    public function find(string $code): ?PackSummary
    {
        $pack = JurisdictionPack::query()->where('code', $code)->first(self::SUMMARY_COLUMNS);

        return $pack instanceof JurisdictionPack ? $this->summary($pack) : null;
    }

    public function chain(string $code): array
    {
        $memoize = DB::transactionLevel() === 0;
        if ($memoize && array_key_exists($code, $this->chainMemo)) {
            return $this->chainMemo[$code];
        }

        // The finite read-only reference catalogue fits in one read; do not query each ancestor.
        $packs = JurisdictionPack::query()->get(self::SUMMARY_COLUMNS)->keyBy('code');
        $chain = [];
        $seen = [];
        $current = $code;

        while ($current !== '' && ! isset($seen[$current]) && isset($packs[$current])) {
            $seen[$current] = true;
            $pack = $packs[$current];
            $chain[] = $this->summary($pack);
            $current = $pack->parent_code ?? '';
        }

        return $memoize ? ($this->chainMemo[$code] = $chain) : $chain;
    }

    public function accounts(string $code): array
    {
        $load = function () use ($code): array {
            $chain = $this->chain($code);
            if ($chain === []) {
                return [];
            }

            // Read only this ancestry in one query, then preserve the original
            // framework-to-country overlay order (the nearest pack wins).
            $rowsByPack = JurisdictionPackAccount::query()
                ->whereIn('pack_code', array_map(static fn (PackSummary $pack): string => $pack->code, $chain))
                ->orderBy('code')
                ->get()
                ->groupBy('pack_code');
            $map = [];
            foreach (array_reverse($chain) as $pack) {
                $rows = $rowsByPack->get($pack->code, collect());
                // Dated versions can share one code. Preserve the legacy
                // single-pack tie lookup rather than invent a new date rule.
                if ($rows->unique('code')->count() !== $rows->count()) {
                    $rows = JurisdictionPackAccount::query()->where('pack_code', $pack->code)->orderBy('code')->get();
                }
                foreach ($rows as $row) {
                    $map[$row->code] = [
                        'code' => $row->code,
                        'name_fr' => $row->name_fr,
                        'name_en' => $row->name_en,
                        'class' => $row->class,
                        'category' => $row->category,
                        'normal_side' => $row->normal_side,
                        'parent_code' => $row->parent_code,
                        'postable' => $row->postable,
                        'role' => $row->role,
                        'section' => $row->section,
                    ];
                }
            }

            uksort($map, static fn (string $a, string $b): int => strnatcmp($a, $b));

            return array_values($map);
        };
        $accounts = DB::transactionLevel() > 0 ? $load() : Cache::remember(JurisdictionCache::accountsKey($code), 3600, $load);

        return array_map(fn (array $row): PackAccount => new PackAccount(
            code: (string) $row['code'],
            nameFr: (string) $row['name_fr'],
            nameEn: $row['name_en'],
            class: (int) $row['class'],
            category: (string) $row['category'],
            normalSide: (string) $row['normal_side'],
            parentCode: $row['parent_code'],
            postable: (bool) $row['postable'],
            role: $row['role'],
            section: $row['section'],
        ), $accounts);
    }

    public function taxRates(string $code, string $onDate): array
    {
        $chain = $this->chain($code);
        if ($chain === []) {
            return [];
        }

        $map = [];
        foreach (array_reverse($chain) as $pack) {
            $rows = JurisdictionTaxRate::query()
                ->where('pack_code', $pack->code)
                ->where(function (Builder $query) use ($onDate): void {
                    $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $onDate);
                })
                ->where(function (Builder $query) use ($onDate): void {
                    $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $onDate);
                })
                ->get();

            foreach ($rows as $row) {
                $map[$row->code] = new TaxRate(
                    code: $row->code,
                    name: $row->name,
                    kind: $row->kind,
                    rate: $row->rate === null ? null : number_format((float) $row->rate, 4, '.', ''),
                    effectiveFrom: $row->effective_from?->toDateString(),
                );
            }
        }

        uksort($map, static fn (string $a, string $b): int => strnatcmp($a, $b));

        return array_values($map);
    }

    private function summary(JurisdictionPack $pack): PackSummary
    {
        return $this->summaryFromRow($this->summaryRow($pack));
    }

    /**
     * @return array{code: string, kind: string, parent_code: string|null, name: string, country: string|null, currency: string|null, framework: string, status: string, verified: bool}
     */
    private function summaryRow(JurisdictionPack $pack): array
    {
        return [
            'code' => $pack->code,
            'kind' => $pack->kind,
            'parent_code' => $pack->parent_code,
            'name' => $pack->name,
            'country' => $pack->country,
            'currency' => $pack->currency,
            'framework' => $pack->framework,
            'status' => $pack->referenceStatus(),
            'verified' => false,
        ];
    }

    /**
     * @param  array{code: string, kind: string, parent_code: string|null, name: string, country: string|null, currency: string|null, framework: string, status: string, verified: bool}  $row
     */
    private function summaryFromRow(array $row): PackSummary
    {
        return new PackSummary(
            code: $row['code'],
            kind: $row['kind'],
            parentCode: $row['parent_code'],
            name: $row['name'],
            country: $row['country'],
            currency: $row['currency'],
            framework: $row['framework'],
            status: $row['status'] === 'verified' ? 'unverified_reference' : $row['status'],
            verified: false,
        );
    }
}
