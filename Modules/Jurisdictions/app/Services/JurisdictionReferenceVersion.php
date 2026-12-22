<?php

namespace Modules\Jurisdictions\Services;

use Illuminate\Support\Facades\DB;
use Modules\Jurisdictions\Models\JurisdictionPack;

final class JurisdictionReferenceVersion
{
    /**
     * A reproducible identifier of observed app reference data, not an official legal edition.
     * Ignore historical verification flags and deployment timestamps.
     */
    public function forPack(string $code): string
    {
        $packs = JurisdictionPack::query()->get(['code', 'kind', 'parent_code', 'name', 'country', 'currency', 'framework', 'source'])->keyBy('code');
        $chain = [];
        while (isset($packs[$code]) && ! isset($chain[$code])) {
            $pack = $packs[$code];
            $chain[$code] = [
                $pack->code, $pack->kind, $pack->parent_code, $pack->name, $pack->country, $pack->currency,
                $pack->framework, $pack->source,
            ];
            $code = $pack->parent_code ?? '';
        }
        $codes = array_keys($chain);
        $payload = ['reference' => array_values($chain)];
        $tables = [
            'jurisdiction_pack_accounts' => ['pack_code', 'code', 'name_fr', 'name_en', 'class', 'category', 'normal_side', 'parent_code', 'postable', 'role', 'section', 'effective_from', 'effective_to'],
            'jurisdiction_tax_rates' => ['pack_code', 'code', 'name', 'kind', 'rate', 'effective_from', 'effective_to', 'source'],
            'jurisdiction_filing_obligations' => ['pack_code', 'code', 'name', 'authority', 'frequency', 'due_rule', 'source'],
        ];
        foreach ($tables as $table => $columns) {
            $rows = DB::table($table)->whereIn('pack_code', $codes)->get($columns);
            // Sort by serialized content, avoiding any dependency on generated IDs.
            $encoded = $rows->map(static fn (object $row): string => json_encode((array) $row, JSON_THROW_ON_ERROR))->all();
            sort($encoded, SORT_STRING);
            $payload[$table] = $encoded;
        }

        return 'sha256:'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
