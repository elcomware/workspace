<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\EntityMonetaryEvidence;
use Illuminate\Support\Facades\DB;

final class FinanceMonetaryEvidence implements EntityMonetaryEvidence
{
    // These are expressly denominated. An empty chart or fiscal calendar is
    // not monetary evidence; a bank's denomination covers its movements.
    private const array TABLES = ['journal_entries', 'invoices', 'fixed_assets', 'bank_accounts'];

    public function exists(int $organizationId, int $entityId): bool
    {
        return $this->any($organizationId, $entityId, null);
    }

    public function hasCurrencyMismatch(int $organizationId, int $entityId, string $currency): bool
    {
        return $this->any($organizationId, $entityId, $currency);
    }

    private function any(int $organizationId, int $entityId, ?string $differentFrom): bool
    {
        foreach (self::TABLES as $table) {
            $rows = DB::table($table)->where('organization_id', $organizationId)->where('legal_entity_id', $entityId);
            if ($differentFrom !== null) {
                $rows->where('currency', '<>', $differentFrom);
            }
            if ($rows->exists()) {
                return true;
            }
        }

        return false;
    }
}
