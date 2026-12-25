<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\AcceptedOrderChoice;
use App\Contracts\Sales\AcceptedOrderChoices;
use Illuminate\Database\Eloquent\Builder;
use Modules\Sales\Models\SalesOrder;

final class SalesAcceptedOrderChoices implements AcceptedOrderChoices
{
    public function options(int $organizationId, string $search, ?int $sellerId = null, ?string $currency = null): array
    {
        $query = $this->base($organizationId)->when($sellerId !== null, fn ($q) => $q->where('seller_id', $sellerId))->when($currency !== null, fn ($q) => $q->where('currency', $currency));
        if (trim($search) !== '') {
            $needle = '%'.strtr(mb_strtolower(trim($search)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(reference) like ? escape '!'", [$needle])
                ->orWhereHas('account', fn ($a) => $a->where('organization_id', $organizationId)->whereRaw("lower(name) like ? escape '!'", [$needle])));
        }

        return array_values($query->orderByDesc('id')->limit(25)->get()->map(self::choice(...))->all());
    }

    public function byIds(int $organizationId, array $ids): array
    {
        if ($ids === [] || count($ids) > 51) {
            return [];
        }

        return $this->base($organizationId)->whereIn('id', $ids)->get()->mapWithKeys(fn (SalesOrder $order) => [$order->id => self::choice($order)])->all();
    }

    /** @return Builder<SalesOrder> */
    private function base(int $organizationId): Builder
    {
        return SalesOrder::query()->where('organization_id', $organizationId)->where('status', 'accepted')
            ->whereNotNull('accepted_at')->whereNotNull('buyer_accepted_on')->whereHas('line')
            ->with('account:id,organization_id,name')->select(['id', 'organization_id', 'account_id', 'reference', 'currency', 'minor_units', 'total']);
    }

    private static function choice(SalesOrder $order): AcceptedOrderChoice
    {
        return new AcceptedOrderChoice($order->id, $order->reference, $order->account->name ?? '', $order->currency, $order->minor_units, $order->total);
    }
}
