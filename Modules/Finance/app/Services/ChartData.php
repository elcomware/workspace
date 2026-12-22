<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Organization;
use Illuminate\Support\Facades\App;
use Modules\Finance\Actions\SetAccountActive;
use Modules\Finance\Models\LedgerAccount;

/** The chart of accounts of an entity with the balance of every account, for the tree screen. */
final class ChartData
{
    public function __construct(
        private readonly LedgerReports $reports,
        private readonly SetAccountActive $active,
        private readonly JurisdictionPacks $packs,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function accounts(Organization $organization, LegalEntitySummary $entity, string $asAt): array
    {
        $accounts = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->orderBy('code')->get();
        $sums = $this->reports->sums($organization->id, $entity->id, '1900-01-01', $asAt, $entity->currency);
        try {
            $blockers = $this->active->blockers($organization, $entity->id);
        } catch (ReportCurrencyMismatch $issue) {
            // Future mismatches can block deactivation without invalidating today's balances.
            $blockers = array_fill_keys($accounts->modelKeys(), $issue->getMessage());
        }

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
        $official = [];
        $french = App::isLocale('fr');
        foreach ($accounts as $account) {
            $natural = $account->normal_side === 'credit' ? Money::negate($rolled[$account->id]) : $rolled[$account->id];
            $pack = $account->pack_code;
            if ($pack !== null && ! isset($official[$pack])) {
                $official[$pack] = [];
                foreach ($this->packs->accounts($pack) as $definition) {
                    $official[$pack][$definition->code] = $definition;
                }
            }
            $definition = $pack === null ? null : ($official[$pack][$account->code] ?? null);
            $officialName = $definition === null
                ? $account->name
                : ($french ? ($definition->nameFr ?: $definition->nameEn) : ($definition->nameEn ?: $definition->nameFr));
            $officialName = $officialName ?: $account->name;

            $rows[] = [
                'id' => $account->id,
                'parentId' => $account->parent_id,
                'code' => $account->code,
                'name' => $account->display_name ?? $officialName,
                'officialName' => $officialName,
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
