<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\GenerationGrantAccess;
use App\Contracts\Commerce\GenerationGrantWitness;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;

/** Current buyer generation admission; no input, reservation, rendering or output. */
final class CurrentGenerationGrantAccess implements GenerationGrantAccess
{
    public function __construct(private readonly EntitlementAuthority $authority, private readonly EntitlementRestrictionHistory $history) {}

    public function current(Organization $organization, User $buyer, int $grantId): ?GenerationGrantWitness
    {
        if (Auth::guard('web')->id() !== $buyer->id || $grantId < 1 || ! Schema::hasTable('commerce_entitlement_grants')) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $grantId): ?GenerationGrantWitness {
            $scope = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)
                ->whereKey($grantId)->first(['id', 'order_id']);
            if ($scope === null) {
                return null;
            }
            $facts = $this->authority->lock($organization, $scope->order_id, metadataOnly: true);
            if ($facts === null || $facts->accepted->buyerUserId !== $buyer->id || $facts->fulfilment !== FulfilmentKind::Generation
                || $facts->accepted->generationQuota !== 1 || $facts->accepted->capability === null || $facts->accepted->outputFormat === null
                || $facts->window->expiresAt === null) {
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

            return new GenerationGrantWitness($organization->id, $buyer->id, $grant->order_id, $grant->line_id, $grant->id,
                $facts->accepted->capability->key, $facts->accepted->capability->version, $facts->accepted->outputFormat,
                $facts->accepted->generationQuota, $facts->window->expiresAt->format('Y-m-d\TH:i:s.u\Z'));
        });
    }
}
