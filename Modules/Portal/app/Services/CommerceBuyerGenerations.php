<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\BuyerGenerationCapability;

/** Bounded retained generation metadata; no private payload/output bytes or current grant claims. */
final class CommerceBuyerGenerations
{
    public function __construct(private readonly CommerceBuyerGrantDirectory $directory) {}

    /** @return array{generations:list<array<string,mixed>>,hasMore:bool} */
    public function page(Organization $organization, User $buyer, int $page): array
    {
        $result = $this->directory->page($organization, $buyer, $page, [FulfilmentKind::Generation]);
        $ids = array_map(static fn (CommerceBuyerGrantRecord $record): int => $record->grant->id, $result['records']);
        $schema = $this->schemaAvailable();
        $states = $schema && $ids !== [] ? $this->states($organization, $ids) : collect();
        $generations = [];
        foreach ($result['records'] as $record) {
            $grant = $record->grant;
            $order = $record->order;
            $state = $states->get($grant->id);
            $phase = ! $schema ? 'unavailable' : ($state === null ? 'not_submitted' : (string) ($state->attempt_phase ?? 'reserved'));
            $retained = $state !== null && $this->retained($state);
            if ($phase === 'completed' && ! $retained) {
                $phase = 'result_unavailable';
            }
            if (! in_array($phase, ['not_submitted', 'reserved', 'running', 'uncertain', 'confirmed_no_output', 'completed', 'result_unavailable', 'unavailable'], true)) {
                $phase = 'unavailable';
            }
            $generations[] = ['id' => $grant->id, 'titleEn' => $order->titleEn, 'titleFr' => $order->titleFr, 'reference' => $order->reference,
                'startsAt' => $grant->starts_at->toISOString(), 'expiresAt' => $grant->expires_at?->toISOString(), 'issuedAt' => $grant->issued_at->toISOString(),
                'phase' => $phase, 'resultRetained' => $retained, 'resultKind' => BuyerGenerationCapability::formForGrant($grant),
                'resultExpiresAt' => $retained ? CarbonImmutable::parse((string) $state->output_expires_at)->toISOString() : null];
        }

        return ['generations' => $generations, 'hasMore' => $result['hasMore']];
    }

    public function hasReservation(Organization $organization, int $grantId): bool
    {
        return ! $this->schemaAvailable() || DB::table('commerce_generation_reservations')->where('organization_id', $organization->id)->where('grant_id', $grantId)->exists();
    }

    /** Resolve retained result id through exact owner scope; final current access authority must still verify it. */
    /** @return array{id:int,filename:string}|null */
    public function result(Organization $organization, User $buyer, int $grantId): ?array
    {
        if (! $this->schemaAvailable()) {
            return null;
        }
        $grant = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)
            ->where('buyer_user_id', $buyer->id)->where('fulfilment', FulfilmentKind::Generation->value)->whereKey($grantId)->first();
        if ($grant === null) {
            return null;
        }
        $form = BuyerGenerationCapability::formForGrant($grant);
        $filename = $form === null ? null : BuyerGenerationCapability::filename($form);
        if ($filename === null) {
            return null;
        }
        $state = $this->states($organization, [$grantId])->get($grantId);

        return $state !== null && $this->retained($state) ? ['id' => (int) $state->output_id, 'filename' => $filename] : null;
    }

    private function schemaAvailable(): bool
    {
        return Schema::hasTable('commerce_generation_reservations') && Schema::hasTable('commerce_generation_attempts') && Schema::hasTable('commerce_generation_outputs');
    }

    /** @param list<int> $ids
     * @return Collection<int,\stdClass>
     */
    private function states(Organization $organization, array $ids): Collection
    {
        return DB::table('commerce_generation_reservations as reservations')
            ->leftJoin('commerce_generation_attempts as attempts', function ($join): void {
                $join->on('attempts.organization_id', '=', 'reservations.organization_id')->on('attempts.grant_id', '=', 'reservations.grant_id')->on('attempts.reservation_id', '=', 'reservations.id');
            })->leftJoin('commerce_generation_outputs as outputs', function ($join): void {
                $join->on('outputs.organization_id', '=', 'attempts.organization_id')->on('outputs.grant_id', '=', 'attempts.grant_id')
                    ->on('outputs.reservation_id', '=', 'attempts.reservation_id')->on('outputs.attempt_id', '=', 'attempts.id');
            })->where('reservations.organization_id', $organization->id)->whereIn('reservations.grant_id', $ids)
            ->get(['reservations.grant_id', 'attempts.phase as attempt_phase', 'outputs.id as output_id', 'outputs.format as output_format',
                'outputs.expires_at as output_expires_at', 'outputs.purged_at as output_purged_at'])->keyBy('grant_id');
    }

    private function retained(\stdClass $state): bool
    {
        return $state->attempt_phase === 'completed' && $state->output_id !== null && $state->output_format === 'html'
            && $state->output_purged_at === null && $state->output_expires_at !== null
            && CarbonImmutable::parse((string) $state->output_expires_at)->gt(now());
    }
}
