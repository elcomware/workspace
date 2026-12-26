<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

/** Confirmation, recording buyer acceptance and pre-acceptance cancellation. */
final class ReviewOrder
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly PurchasableOffers $offers,
    ) {}

    public function confirm(Organization $organization, Membership $actor, SalesOrder $order, int $revision): SalesOrder
    {
        return $this->transition($organization, $actor, $order, $revision, 'confirmed', []);
    }

    public function accept(Organization $organization, Membership $actor, SalesOrder $order, int $revision, string $buyerAcceptedOn, string $reference): SalesOrder
    {
        $reference = trim($reference);
        Validator::make(['buyer_accepted_on' => $buyerAcceptedOn, 'acceptance_reference' => $reference], [
            'buyer_accepted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'acceptance_reference' => ['required', 'string', 'max:160'],
        ])->validate();

        return $this->transition($organization, $actor, $order, $revision, 'accepted', ['buyer_accepted_on' => $buyerAcceptedOn, 'acceptance_reference' => $reference]);
    }

    public function cancel(Organization $organization, Membership $actor, SalesOrder $order, int $revision, string $reason): SalesOrder
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        return $this->transition($organization, $actor, $order, $revision, 'cancelled', ['cancellation_reason' => $reason]);
    }

    /** @param array<string,string> $data */
    private function transition(Organization $organization, Membership $actor, SalesOrder $order, int $revision, string $target, array $data): SalesOrder
    {
        abort_unless($order->organization_id === $organization->id, 404);

        return DB::transaction(function () use ($organization, $actor, $order, $revision, $target, $data): SalesOrder {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.orders.view');
            $permission = match ($target) {
                'confirmed' => 'sales.orders.confirm',
                'accepted' => 'sales.orders.accept',
                'cancelled' => 'sales.orders.cancel',
                default => throw new \LogicException('Unknown order transition.'),
            };
            $actor = $this->access->lockGlobalPermission($organization, $actor, $permission);
            $locked = SalesOrder::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($order->id);
            if ($locked->origin !== 'fixed_request') {
                throw ValidationException::withMessages(['revision' => __('Order changed. Review the latest version.')]);
            }
            if ($locked->status === $target && $locked->revision === $revision + 1) {
                $matches = match ($target) {
                    'accepted' => $locked->buyer_accepted_on?->toDateString() === $data['buyer_accepted_on'] && $locked->acceptance_reference === $data['acceptance_reference'],
                    'cancelled' => $locked->cancellation_reason === $data['cancellation_reason'],
                    default => true,
                };
                if ($matches) {
                    return $locked;
                }
            }
            $permitted = match ($target) {
                'confirmed' => $locked->status === 'requested',
                'accepted' => $locked->status === 'confirmed',
                'cancelled' => in_array($locked->status, ['requested', 'confirmed'], true),
            };
            if (! $permitted || $locked->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => __('Order changed. Review the latest version.')]);
            }
            if ($target !== 'cancelled') {
                $account = Account::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($locked->account_id);
                $line = SalesOrderLine::query()->where('organization_id', $organization->id)->where('sales_order_id', $locked->id)->firstOrFail();
                $snapshot = $this->offers->lock($organization->id, $line->offer_code, $locked->currency, now()->toDateString());
                if ($account->status !== 'active' || $snapshot === null || $snapshot->id !== $line->purchase_policy_id
                    || $snapshot->publicationHash !== $line->publication_hash || $snapshot->sellerId !== $locked->seller_id) {
                    throw ValidationException::withMessages(['offer_code' => __('The offer has changed or is not available. Choose the current offer.')]);
                }
            }
            if ($target === 'accepted' && ($locked->confirmed_at === null || $data['buyer_accepted_on'] < $locked->confirmed_at->toDateString())) {
                throw ValidationException::withMessages(['buyer_accepted_on' => __('Acceptance cannot be before confirmation.')]);
            }
            $actorFields = match ($target) {
                'confirmed' => ['confirmed_by' => $actor->id, 'confirmed_at' => now()],
                'accepted' => ['accepted_by' => $actor->id, 'accepted_at' => now()],
                default => ['cancelled_by' => $actor->id, 'cancelled_at' => now()],
            };
            $locked->forceFill([...$data, ...$actorFields, 'status' => $target, 'revision' => $revision + 1])->save();
            // Only identifiers/state are audited, not acceptance references or free-text reasons.
            $this->audit->record($organization, $actor, 'sales.order.'.$target, 'sales_order', $locked->id, ['revision' => $locked->revision]);

            return $locked;
        });
    }
}
