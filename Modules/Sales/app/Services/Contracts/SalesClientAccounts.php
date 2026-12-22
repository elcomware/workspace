<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\ClientAccounts;
use Modules\Sales\Models\Account;

/** Sales' implementation of the core client account directory. */
final class SalesClientAccounts implements ClientAccounts
{
    public function names(int $organizationId): array
    {
        $names = [];
        foreach (Account::query()->where('organization_id', $organizationId)->orderBy('name')->get(['id', 'name']) as $account) {
            $names[$account->id] = $account->name;
        }

        return $names;
    }

    public function exists(int $organizationId, int $accountId): bool
    {
        return Account::query()->where('organization_id', $organizationId)->whereKey($accountId)->exists();
    }

    public function shortCode(int $organizationId, int $accountId): ?string
    {
        return Account::query()->where('organization_id', $organizationId)->whereKey($accountId)->first(['short_code'])?->short_code;
    }
}
