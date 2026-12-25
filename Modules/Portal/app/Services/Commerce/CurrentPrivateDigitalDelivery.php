<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\PrivateDigitalDeliveryWitness;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;

/** Current authenticated file-delivery witness from an existing immutable grant; no issuance or storage I/O. */
final class CurrentPrivateDigitalDelivery implements PrivateDigitalDeliveryAuthority
{
    public function __construct(private readonly EntitlementAuthority $authority, private readonly EntitlementRestrictionHistory $history) {}

    public function current(Organization $organization, User $buyer, int $grantId): ?PrivateDigitalDeliveryWitness
    {
        if (Auth::guard('web')->id() !== $buyer->id || $grantId < 1 || ! Schema::hasTable('commerce_entitlement_grants')) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $grantId): ?PrivateDigitalDeliveryWitness {
            // Scope first without a lock. Immutable order identity then lets the shared authority acquire
            // organization and source locks in the same order used by issue, reserve, hold and revoke.
            $scope = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)
                ->whereKey($grantId)->first(['id', 'order_id']);
            if ($scope === null) {
                return null;
            }
            $facts = $this->authority->lock($organization, $scope->order_id, metadataOnly: true);
            if ($facts === null || $facts->accepted->buyerUserId !== $buyer->id || $facts->accepted->release === null
                || ! in_array($facts->fulfilment, [FulfilmentKind::Software, FulfilmentKind::Template], true)) {
                return null;
            }
            $grant = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)
                ->whereKey($grantId)->lockForUpdate()->first();
            if ($grant === null || ! EntitlementGrantFacts::matches($grant, $facts)) {
                return null;
            }
            $state = $this->history->read($grant);
            if ($state === null || $facts->window->localStateAt(now()->toDateTimeImmutable(), $state['restrictions']) !== LocalEntitlementState::WindowOpen) {
                return null;
            }

            return new PrivateDigitalDeliveryWitness($organization->id, $buyer->id, $grant->order_id, $grant->line_id,
                $grant->id, $grant->generation, $facts->accepted->release, $facts->fulfilment);
        });
    }
}
