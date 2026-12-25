<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\VerifiedBuyerOrder;
use App\Models\User;
use Modules\Portal\Models\CommerceBuyerBinding;
use Modules\Portal\Models\CommerceBuyerClaim;
use Modules\Portal\Services\Commerce\BuyerIdentityWitness;

final class CommerceBuyerDirectory implements BuyerOrderAccess
{
    public function __construct(private readonly BuyerIdentityWitness $witness) {}

    public function find(User $buyer, int $organizationId, int $orderId): ?VerifiedBuyerOrder
    {
        $recipient = User::query()->find($buyer->id);
        if (! $recipient instanceof User || ! $recipient->hasVerifiedEmail()) {
            return null;
        }
        $binding = CommerceBuyerBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->where('user_id', $recipient->id)->whereNull('revoked_at')->first();
        if (! $binding instanceof CommerceBuyerBinding) {
            return null;
        }
        $claim = CommerceBuyerClaim::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->where('target_user_id', $recipient->id)->whereNull('revoked_at')->whereNotNull('redeemed_at')->find($binding->claim_id);
        if (! $claim instanceof CommerceBuyerClaim || $claim->redeemed_at === null || $claim->redeemed_at->lt($claim->issued_at) || $claim->redeemed_at->gte($claim->expires_at) || $claim->redeemed_at->gt(now()) || ! $claim->redeemed_at->eq($binding->verified_at)) {
            return null;
        }
        $order = $this->witness->matches($recipient, $claim, false);

        return $order === null ? null : BuyerIdentityWitness::describe($binding, $order, $recipient);
    }
}
