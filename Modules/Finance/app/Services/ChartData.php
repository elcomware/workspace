<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Models\Organization;
use Modules\Finance\Actions\SetAccountActive;
use Modules\Finance\Models\LedgerAccount;

/** The chart of accounts of an entity with the balance of every account, for the tree screen. */
final class ChartData
{
    public function __construct(
        private readonly LedgerReports $reports,
        private readonly SetAccountActive $active,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function accounts(Organization $organization, LegalEntitySummary $entity, string $asAt): array
    {
        $accounts = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->orderBy('code')->get();
        $sums = $this->reports->sums($organization->id, $entity->id, '1900-01-01', $asAt);
        $blockers = $this->active->blockers($organization, $entity->id);

        // Net debit per account, rolled up into the accounts above it.
        $net = [];
        foreach ($accounts as $account) {
            $s = $sums[$account->id] ?? null;
            $net[$account->id] = $s === null ? '0.0000' : Money::sub(Money::add($s['open_debit'], $s['move_debit']), Money::add($s['open_credit'], $s['move_credit']));
        }
        $byId = $accounts->keyBy('id');
        $rolled = $net;
        foreach ($accounts as $account) {
            $up = $account->parent_id;
            $guard = 0;
            while ($up !== null && $byId->has($up) && $guard++ < 12) {
                $rolled[$up] = Money::add($rolled[$up], $net[$account->id]);
                $up = $byId->get($up)->parent_id;
            }
        }

        $rows = [];
        foreach ($accounts as $account) {
            $natural = $account->normal_side === 'credit' ? Money::negate($rolled[$account->id]) : $rolled[$account->id];
            $rows[] = [
                'id' => $account->id,
                'parentId' => $account->parent_id,
                'code' => $account->code,
                'name' => $account->display_name ?? $account->name,
                'officialName' => $account->name,
                'class' => $account->class ?? (int) substr($account->code, 0, 1),
                'side' => $account->normal_side,
                'postable' => $account->postable,
                'active' => $account->active,
                'inChart' => $account->pack_code !== null,
                'role' => $account->role,
                'balance' => Money::isZero($natural) ? '0.0000' : $natural,
                'blocker' => $account->active ? ($blockers[$account->id] ?? null) : null,
            ];
        }

        return $rows;
    }
}
