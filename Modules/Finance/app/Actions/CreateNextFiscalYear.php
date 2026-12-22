<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Services\FiscalCalendar;

/** Creates the twelve month periods of the fiscal year after the last one the entity has. */
final class CreateNextFiscalYear
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly FiscalCalendar $calendar,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $entityId): string
    {
        return DB::transaction(function () use ($organization, $actor, $entityId): string {
            $entity = $this->entities->lock($organization->id, $entityId);
            if ($entity === null || $entity->status !== 'active') {
                throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
            }
            $last = FiscalPeriod::query()->ofEntity($organization->id, $entity->id)->orderByDesc('ends')->first();
            $date = $last instanceof FiscalPeriod ? $last->ends->copy()->addDay()->toDateString() : now()->toDateString();
            $this->calendar->ensureYear($organization->id, $entity->id, $date, $entity->fiscalYearStartMonth);
            $this->audit->record($organization, $actor, 'finance.fiscal_year.created', 'legal_entity', $entity->id, ['from' => $date]);

            return $date;
        });
    }
}
