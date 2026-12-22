<?php

namespace Modules\Operations\Queries;

use App\Contracts\Access\Approvals;
use Illuminate\Database\Eloquent\Collection;
use Modules\Operations\Models\PurchaseOrder;

final class ProcurementProcessHealth
{
    public function __construct(private readonly Approvals $approvals) {}

    /** @return array{counts:array{pending:int,approved:int,rejected:int,unknown:int},oldestPending:list<array{id:int,reference:string,createdAt:?string}>} */
    public function forOrganization(int $organizationId): array
    {
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'unknown' => 0];
        $oldestPending = [];

        PurchaseOrder::query()->where('organization_id', $organizationId)->whereNotNull('approval_id')
            ->select(['id', 'reference', 'approval_id'])
            ->chunkById(250, function (Collection $orders) use ($organizationId, &$counts, &$oldestPending): void {
                $timings = $this->approvals->timings($organizationId, $orders->pluck('approval_id')->all());
                foreach ($orders as $order) {
                    $approval = $timings[$order->approval_id] ?? null;
                    $state = match ($approval['status'] ?? null) {
                        'pending' => 'pending',
                        'approved' => 'approved',
                        'rejected' => 'rejected',
                        default => 'unknown',
                    };
                    $counts[$state]++;
                    if ($state === 'pending') {
                        $oldestPending[] = ['id' => $order->id, 'reference' => $order->reference, 'createdAt' => $approval['createdAt'] ?? null];
                    }
                }
                usort($oldestPending, static fn (array $a, array $b): int => [
                    $a['createdAt'] === null, $a['createdAt'], $a['id'],
                ] <=> [$b['createdAt'] === null, $b['createdAt'], $b['id']]);
                $oldestPending = array_slice($oldestPending, 0, 12);
            });

        return ['counts' => $counts, 'oldestPending' => $oldestPending];
    }
}
