<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;

/** Adds a sub-account under an account of the chart. Category, side, class and section come from the parent. */
final class AddSubAccount
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $entityId, int $parentId, string $code, string $name): LedgerAccount
    {
        $code = trim($code);
        $name = trim($name);

        return DB::transaction(function () use ($organization, $actor, $entityId, $parentId, $code, $name): LedgerAccount {
            $parent = LedgerAccount::query()->ofEntity($organization->id, $entityId)->whereKey($parentId)->lockForUpdate()->first();
            if (! $parent instanceof LedgerAccount) {
                throw ValidationException::withMessages(['parent' => 'The parent account was not found.']);
            }
            if ($parent->role === 'provider_clearing') {
                throw ValidationException::withMessages(['parent' => __('A dedicated provider clearing account cannot have subaccounts.')]);
            }
            if (preg_match('/^[0-9A-Za-z]{1,32}$/', $code) !== 1 || ! str_starts_with($code, $parent->code) || strlen($code) <= strlen($parent->code)) {
                throw ValidationException::withMessages(['code' => 'The code must start with '.$parent->code.' and be longer, for example '.$parent->code.'1.']);
            }
            if ($name === '' || mb_strlen($name) > 160) {
                throw ValidationException::withMessages(['name' => 'Give the account a name of up to 160 characters.']);
            }
            if (LedgerAccount::query()->ofEntity($organization->id, $entityId)->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'The code '.$code.' is already used by another account.']);
            }
            if (! $parent->active) {
                throw ValidationException::withMessages(['parent' => 'The parent account is deactivated.']);
            }

            $account = LedgerAccount::create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $entityId,
                'parent_id' => $parent->id,
                'code' => $code,
                'name' => $name,
                'category' => $parent->category,
                'normal_side' => $parent->normal_side,
                'class' => $parent->class,
                'section' => $parent->section,
                'pack_code' => $parent->pack_code,
                'postable' => true,
                'active' => true,
            ]);
            $this->audit->record($organization, $actor, 'finance.account.added', 'ledger_account', $account->id, ['code' => $code, 'parent' => $parent->code]);

            return $account;
        });
    }
}
