<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;

/** Sets the entity's own label for an account. The official name stays as it is. */
final class RenameAccount
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $entityId, int $accountId, ?string $displayName): LedgerAccount
    {
        $account = LedgerAccount::query()->ofEntity($organization->id, $entityId)->whereKey($accountId)->first();
        if (! $account instanceof LedgerAccount) {
            throw ValidationException::withMessages(['account' => 'The account was not found.']);
        }
        $label = $displayName !== null ? trim($displayName) : '';
        if (mb_strlen($label) > 200) {
            throw ValidationException::withMessages(['display_name' => 'Use up to 200 characters.']);
        }
        $account->forceFill(['display_name' => $label === '' || $label === $account->name ? null : $label])->save();
        $this->audit->record($organization, $actor, 'finance.account.renamed', 'ledger_account', $account->id, ['display_name' => $account->display_name]);

        return $account;
    }
}
