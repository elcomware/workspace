<?php

namespace Modules\Portal\Queries;

use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\ClientDigitalPurchaseIdentity;
use Modules\Portal\Services\Commerce\EntitlementRestrictionHistory;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementWindow;

final readonly class ClientDigitalPurchaseAccessRegister
{
    public function __construct(private AcceptedDigitalOrders $orders, private EntitlementRestrictionHistory $history) {}

    /** Historical digital purchase and local grant restriction metadata, not payment or delivery authorization.
     * @return array<string,mixed>
     */
    public function read(Organization $organization, int $client, int $page, bool $includeHoldIds = false): array
    {
        $result = DB::table('commerce_verified_intents')->where('organization_id', $organization->id)->where('buyer_user_id', $client)
            ->whereNotNull('consumed_order_id')->orderByDesc('consumed_order_id')
            ->paginate(20, ['consumed_order_id', 'intent_id', 'snapshot_digest'], page: $page);
        $ids = array_values(array_map(static fn ($row): int => (int) $row->consumed_order_id, $result->items()));
        $orders = $this->orders->findMany($organization->id, $ids);
        // Current entitlement issuance creates generation one. Never infer access from a future generation.
        $grants = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $client)
            ->whereIn('order_id', $ids)->where('generation', 1)->get()->keyBy('order_id');
        $histories = $this->history->readMany($organization->id, array_values($grants->pluck('id')->all()));
        $rows = [];
        foreach ($result->items() as $record) {
            $orderId = (int) $record->consumed_order_id;
            $accepted = $orders[$orderId] ?? null;
            $safe = $accepted !== null && ClientDigitalPurchaseIdentity::matchesIntent($accepted, $organization->id, $client, $record);
            $grant = $grants->get($orderId);
            $matchingGrant = $safe && $grant !== null && ClientDigitalPurchaseIdentity::matchesGrant($grant, $accepted);
            $history = $matchingGrant ? ($histories[$grant->id] ?? null) : null;
            $state = $safe && $grant === null ? 'not_issued' : 'unavailable';
            if ($history !== null) {
                try {
                    $window = new EntitlementWindow($grant->starts_at->toDateTimeImmutable(), $grant->expires_at?->toDateTimeImmutable());
                    $state = $window->localStateAt(now()->toDateTimeImmutable(), $history['restrictions'])->value;
                } catch (InvalidArgumentException) {
                    $state = 'unavailable';
                }
            }
            $rows[] = [
                'id' => $orderId, 'reference' => $safe ? $accepted->order->reference : null,
                'title' => $safe ? (str_starts_with(app()->getLocale(), 'fr') ? $accepted->order->titleFr : $accepted->order->titleEn) : null,
                'state' => $state, 'grantId' => $matchingGrant ? $grant->id : null,
                'revision' => $history['revision'] ?? null, 'holdCount' => count($history['holds'] ?? []), 'holdIds' => $includeHoldIds ? ($history['holds'] ?? []) : [], 'expiresAt' => $matchingGrant ? $grant->expires_at?->toIso8601String() : null,
            ];
        }

        return ['rows' => $rows, 'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage()];
    }
}
