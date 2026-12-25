<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\LedgerAccount;

/**
 * The management chart the finance desk reports on. Each ledger account code
 * maps to one statement line; journal types say which lines a manual entry
 * debits and credits and which cash-flow activity it belongs to.
 */
final class LedgerChart
{
    /**
     * The roles the finance desk reports on: key => [label, category]. The account that plays each
     * role comes from the entity's chart (the `role` column), never from a fixed code.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const array ROLES = [
        'cash' => ['Cash and bank', 'asset'],
        'receivable' => ['Trade receivables', 'asset'],
        'provider_clearing' => ['Funds with payment providers', 'asset'],
        'stock' => ['Inventory', 'asset'],
        'equipment' => ['Equipment at cost', 'asset'],
        'depreciation' => ['Accumulated depreciation', 'asset'],
        'vendor' => ['Supplier balances', 'liability'],
        'vat_collected' => ['VAT collected', 'liability'],
        'equipmentVendor' => ['Equipment payable', 'liability'],
        'wages' => ['Net salaries payable', 'liability'],
        'provisions' => ['Payroll deductions and provisions', 'liability'],
        'shortLoan' => ['Short-term loans', 'liability'],
        'longLoan' => ['Long-term loans', 'liability'],
        'capital' => ['Contributed capital', 'equity'],
        'drawings' => ['Distributions', 'liability'],
        'sales' => ['Operating revenue', 'income'],
        'direct' => ['Direct delivery costs', 'expense'],
        'payroll' => ['Staff costs', 'expense'],
        'overhead' => ['Operating expenses', 'expense'],
        'wear' => ['Depreciation expense', 'expense'],
        'interest' => ['Interest expense', 'expense'],
        'tax' => ['Income tax expense', 'expense'],
    ];

    private const array CREDIT_NORMAL = ['depreciation', 'vendor', 'vat_collected', 'equipmentVendor', 'wages', 'provisions', 'shortLoan', 'longLoan', 'capital', 'sales', 'drawings'];

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> [label, debit key, credit key, cash-flow group] */
    public const array JOURNAL_TYPES = [
        ['Operating expense', 'overhead', 'cash', 'Operations'],
        ['Paid project cost', 'direct', 'cash', 'Operations'],
        ['Supplier bill', 'overhead', 'vendor', ''],
        ['Project supplier bill', 'direct', 'vendor', ''],
        ['Pay supplier', 'vendor', 'cash', 'Operations'],
        ['Buy equipment', 'equipment', 'cash', 'Investing'],
        ['Equipment on credit', 'equipment', 'equipmentVendor', ''],
        ['Pay equipment supplier', 'equipmentVendor', 'cash', 'Investing'],
        ['Depreciate equipment', 'wear', 'depreciation', ''],
        ['Buy inventory', 'stock', 'cash', 'Operations'],
        ['Use inventory on project', 'direct', 'stock', ''],
        ['Contribute capital', 'cash', 'capital', 'Financing'],
        ['Pay dividend', 'drawings', 'cash', 'Financing'],
        ['Short-term borrowing', 'cash', 'shortLoan', 'Financing'],
        ['Long-term borrowing', 'cash', 'longLoan', 'Financing'],
        ['Repay short-term loan', 'shortLoan', 'cash', 'Financing'],
        ['Repay long-term loan', 'longLoan', 'cash', 'Financing'],
        ['Interest payment', 'interest', 'cash', 'Operations'],
        ['Income tax payment', 'tax', 'cash', 'Operations'],
        ['Settle payroll provisions', 'provisions', 'cash', 'Operations'],
    ];

    /** @return array{0: string, 1: string, 2: string, 3: string}|null */
    public static function journalType(string $label): ?array
    {
        foreach (self::JOURNAL_TYPES as $type) {
            if ($type[0] === $label) {
                return $type;
            }
        }

        return null;
    }

    /** Statement key for a ledger account: its role when it has a known one, else a key by category. */
    public static function keyFor(string $category, ?string $role = null): string
    {
        if ($role !== null && isset(self::ROLES[$role])) {
            return $role;
        }

        return match ($category) {
            'asset' => 'cash',
            'liability' => 'vendor',
            'equity' => 'capital',
            'income' => 'sales',
            default => 'overhead',
        };
    }

    public static function creditNormal(string $key): bool
    {
        return in_array($key, self::CREDIT_NORMAL, true);
    }

    /**
     * The statement key of every account of an entity (a sub-account such as 5211 takes the role
     * of the account it sits under), by account id.
     *
     * @return array<int, string>
     */
    public static function keysByAccount(int $organizationId, int $entityId): array
    {
        $rows = LedgerAccount::query()->ofEntity($organizationId, $entityId)->get(['id', 'parent_id', 'category', 'role'])->keyBy('id');
        $keys = [];
        foreach ($rows as $row) {
            $node = $row;
            $guard = 0;
            while ($node->role === null && $node->parent_id !== null && $rows->has($node->parent_id) && $guard++ < 8) {
                $node = $rows->get($node->parent_id);
            }
            $keys[$row->id] = self::keyFor($row->category, $node->role);
        }

        return $keys;
    }

    /**
     * The entity's ledger account for a role. When the entity's chart is not in place yet, it is
     * applied first. The entity defaults to the organisation's primary one.
     */
    public static function account(int $organizationId, string $key, ?int $entityId = null): LedgerAccount
    {
        $entityId ??= app(LegalEntities::class)->primary($organizationId)?->id;
        if ($entityId === null) {
            throw ValidationException::withMessages(['entity' => 'This organisation has no legal entity yet.']);
        }

        $find = fn (): ?LedgerAccount => LedgerAccount::query()->ofEntity($organizationId, $entityId)->where('role', $key)->first();
        $account = $find();
        if (! $account instanceof LedgerAccount) {
            app(ApplyChartOfAccounts::class)->handle(Organization::query()->findOrFail($organizationId), $entityId);
            $account = $find();
        }
        if (! $account instanceof LedgerAccount) {
            throw ValidationException::withMessages(['entity' => 'The chart of accounts has no account for "'.(self::ROLES[$key][0] ?? $key).'". Open the chart of accounts and apply the country rules.']);
        }

        return $account;
    }
}
