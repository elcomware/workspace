<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\Contracts\DatabaseAccountingYears;
use Modules\Access\Services\PreviewEntityAccountingTransition;

final class ConfirmEntityAccountingBaseline
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly DatabaseAccountingYears $years,
        private readonly PreviewEntityAccountingTransition $preview,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $org, Membership $actor, int $entityId, string $start, string $end): void
    {
        DB::transaction(function () use ($org, $actor, $entityId, $start, $end): void {
            $entity = $this->entities->lock($org->id, $entityId);
            abort_unless($entity !== null && $entity->status === 'active', 404);
            $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
                ->where('user_id', $actor->user_id)->where('status', 'active')->first();
            $user = $member === null ? null : User::query()->find($member->user_id);
            abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail()
                && $this->access->hasPermission($user, $org, 'access.manage'), 403);
            $candidate = DatabaseAccountingYears::project(now()->toDateString(), $entity->fiscalYearStartMonth);
            if ($candidate->start !== $start || $candidate->end !== $end) {
                throw ValidationException::withMessages(['starts_on' => __('The displayed accounting year changed. Reopen the preview.')]);
            }

            $windows = $this->years->windows($org->id, $entityId);
            if ($windows->exists()) {
                throw ValidationException::withMessages(['starts_on' => __('An accounting year is already confirmed for this entity.')]);
            }
            if ($this->preview->baselineConflict($org->id, $entityId, $candidate)) {
                throw ValidationException::withMessages(['starts_on' => __('Existing accounting records conflict with these dates.')]);
            }

            $id = $windows->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'starts_on' => $start,
                'ends_on' => $end, 'start_month' => $candidate->startMonth,
                'confirmed_by' => $member->id, 'confirmed_at' => now(),
            ]);
            $this->audit->record($org, $member, 'calendar.accounting_baseline.confirmed', 'entity_accounting_year_window', $id, [
                'entity_id' => $entityId, 'starts_on' => $start, 'ends_on' => $end, 'start_month' => $candidate->startMonth,
            ]);
        });
    }
}
