<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** Fixed assets of an entity with their depreciation to date. */
final class AssetsData
{
    /** @return array{assets: list<array<string, mixed>>, cost: string, depreciated: string, net: string} */
    public function forEntity(int $organizationId, int $entityId): array
    {
        $depreciated = DB::table('depreciation_entries')->where('organization_id', $organizationId)->groupBy('asset_id')->selectRaw('asset_id, SUM(amount) as total')->pluck('total', 'asset_id');
        $rows = [];
        $cost = $accumulated = '0.0000';
        foreach (DB::table('fixed_assets')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->orderBy('acquired_on')->orderBy('id')->get() as $asset) {
            $done = Money::of($depreciated[$asset->id] ?? 0);
            $monthly = $asset->useful_months > 0 ? bcdiv(Money::of($asset->cost), (string) $asset->useful_months, Money::SCALE) : '0.0000';
            $cost = Money::add($cost, Money::of($asset->cost));
            $accumulated = Money::add($accumulated, $done);
            $rows[] = [
                'id' => (int) $asset->id,
                'tag' => $asset->tag,
                'name' => $asset->name,
                'cost' => Money::of($asset->cost),
                'acquiredOn' => substr((string) $asset->acquired_on, 0, 10),
                'usefulMonths' => (int) $asset->useful_months,
                'monthly' => $monthly,
                'depreciated' => $done,
                'net' => Money::sub(Money::of($asset->cost), $done),
                'custodianId' => $asset->custodian_id !== null ? (int) $asset->custodian_id : null,
            ];
        }

        return ['assets' => $rows, 'cost' => $cost, 'depreciated' => $accumulated, 'net' => Money::sub($cost, $accumulated)];
    }
}
