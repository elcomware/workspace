<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseGenerationRules;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseRequestDisposition;

/** At most one immutable initial reservation; no dispatch, refund, result or uncertain-outcome retry. */
final class ReserveGeneration
{
    public function __construct(private readonly EntitlementAuthority $authority, private readonly EntitlementRestrictionHistory $history, private readonly GenerationPayloadAuthority $payloads, private readonly AuditTrail $audit) {}

    public function reserve(Organization $organization, User $buyer, int $orderId, string $requestId, string $payloadId): ?GenerationReservation
    {
        if (Auth::guard('web')->id() !== $buyer->id || ! self::validId($requestId) || ! self::validId($payloadId)
            || ! Schema::hasTable('commerce_generation_reservations')) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId, $requestId, $payloadId): ?GenerationReservation {
            $facts = $this->authority->lock($organization, $orderId);
            if ($facts === null || $facts->fulfilment !== FulfilmentKind::Generation || $facts->accepted->buyerUserId !== $buyer->id
                || $facts->accepted->generationQuota !== 1 || $facts->accepted->capability === null || $facts->accepted->outputFormat === null) {
                return null;
            }
            $accepted = $facts->accepted;
            $grant = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->where('order_id', $orderId)
                ->where('line_id', $accepted->order->lineId)->latest('generation')->lockForUpdate()->first();
            if ($grant === null || ! EntitlementGrantFacts::matches($grant, $facts)) {
                return null;
            }
            $state = $this->history->read($grant);
            if ($state === null || $facts->window->localStateAt(now()->toDateTimeImmutable(), $state['restrictions']) !== LocalEntitlementState::WindowOpen) {
                return null;
            }
            $payload = $this->payloads->lock($organization->id, $buyer->id, $orderId, $accepted->order->lineId, $payloadId);
            if ($payload === null || $payload->organizationId !== $organization->id || $payload->buyerUserId !== $buyer->id
                || $payload->orderId !== $orderId || $payload->lineId !== $accepted->order->lineId || $payload->payloadId !== $payloadId
                || $payload->capabilityKey !== $accepted->capability->key || $payload->capabilityVersion !== $accepted->capability->version
                || $payload->format !== $accepted->outputFormat || ! preg_match('/^[a-f0-9]{64}$/D', $payload->digest)) {
                return null;
            }
            $existing = DB::table('commerce_generation_reservations')->where('organization_id', $organization->id)->where('grant_id', $grant->id)->lockForUpdate()->first();
            if ($existing !== null && $existing->phase !== GenerationAttemptPhase::Reserved->value) {
                return null;
            }
            $decision = OneUseGenerationRules::decideRequest($existing === null ? null : GenerationAttemptPhase::Reserved,
                $existing !== null && $existing->request_id === $requestId,
                $existing !== null && $existing->payload_id === $payloadId && hash_equals((string) $existing->payload_digest, $payload->digest)
                    && $existing->capability_key === $payload->capabilityKey && $existing->capability_version === $payload->capabilityVersion && $existing->output_format === $payload->format);
            if ($decision === OneUseRequestDisposition::ReturnExisting && $existing !== null) {
                return new GenerationReservation((int) $existing->id, $grant->id);
            }
            if ($decision !== OneUseRequestDisposition::ReservationCandidate) {
                return null;
            }
            $id = DB::table('commerce_generation_reservations')->insertGetId(['organization_id' => $organization->id, 'grant_id' => $grant->id,
                'request_id' => $requestId, 'payload_id' => $payloadId, 'payload_digest' => $payload->digest, 'capability_key' => $payload->capabilityKey,
                'capability_version' => $payload->capabilityVersion, 'output_format' => $payload->format, 'phase' => GenerationAttemptPhase::Reserved->value, 'reserved_at' => now()]);
            $this->audit->record($organization, null, 'commerce.generation.reserved', 'commerce_entitlement_grant', $grant->id, ['reservation_id' => $id]);

            return new GenerationReservation($id, $grant->id);
        });
    }

    private static function validId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id) === 1;
    }
}
