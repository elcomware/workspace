<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\DigitalEntitlementGrant;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementRestrictions;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;

/** One immutable initial generation; never issues a new generation or access token on replay. */
final class IssueCommerceEntitlement implements DigitalEntitlementIssuance
{
    public function __construct(private readonly EntitlementAuthority $authority, private readonly AuditTrail $audit, private readonly EntitlementRestrictionHistory $history) {}

    public function issue(Organization $organization, int $orderId): ?DigitalEntitlementGrant
    {
        return DB::transaction(function () use ($organization, $orderId): ?DigitalEntitlementGrant {
            $facts = $this->authority->lock($organization, $orderId);
            if ($facts === null || ! Schema::hasTable('commerce_entitlement_grants') || ! Schema::hasTable('commerce_entitlement_events')
                || $facts->window->localStateAt(now()->toDateTimeImmutable(), new EntitlementRestrictions) !== LocalEntitlementState::WindowOpen) {
                return null;
            }
            $lineId = $facts->accepted->order->lineId;
            $grant = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('order_id', $orderId)
                ->where('line_id', $lineId)->latest('generation')->lockForUpdate()->first();
            if ($grant !== null) {
                // Different evidence/window/identity cannot silently reset access or revive an old generation.
                $state = $this->history->read($grant);

                return $state !== null && $facts->window->localStateAt(now()->toDateTimeImmutable(), $state['restrictions']) === LocalEntitlementState::WindowOpen
                    && EntitlementGrantFacts::matches($grant, $facts) ? EntitlementGrantFacts::describe($grant) : null;
            }
            $grant = CommerceEntitlementGrant::query()->create([...EntitlementGrantFacts::fields($facts), 'issued_at' => now()]);
            $this->audit->record($organization, null, 'commerce.entitlement.issued', 'commerce_entitlement_grant', $grant->id,
                ['order_id' => $orderId, 'line_id' => $lineId, 'generation' => 1]);

            return EntitlementGrantFacts::describe($grant);
        });
    }
}
