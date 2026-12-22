<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\LedgerAccount;

/** Which legal entity's books a request is about: `?entity=<id>`, else the primary entity. */
final class FinanceEntities
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly JurisdictionPacks $packs,
        private readonly ApplyChartOfAccounts $apply,
        private readonly FiscalCalendar $calendar,
    ) {}

    public function current(Request $request, Organization $organization): LegalEntitySummary
    {
        $asked = $request->input('entity');
        $entity = is_numeric($asked) ? $this->entities->find($organization->id, (int) $asked) : $this->entities->primary($organization->id);
        abort_unless($entity instanceof LegalEntitySummary, 404);

        return $entity;
    }

    /** Makes sure the entity has its chart and this fiscal year's periods (the first time its books are opened). */
    public function prepare(Organization $organization, LegalEntitySummary $entity): void
    {
        if (! LedgerAccount::query()->ofEntity($organization->id, $entity->id)->exists() && $this->packs->accounts($entity->packCode) !== []) {
            $this->apply->handle($organization, $entity->id);
        }
        // Opening established books is a read. Only provisioning missing intervals
        // requires a write lock; retain the locked recheck before any insert.
        if ($entity->status !== 'active') {
            return;
        }
        $window = $this->calendar->window($organization->id, $entity->id, now()->toDateString(), $entity->fiscalYearStartMonth);
        if ($window === null || ! $this->calendar->hasMissingPeriods($organization->id, $entity->id, $window)) {
            return;
        }

        DB::transaction(function () use ($organization, $entity): void {
            $current = $this->entities->lock($organization->id, $entity->id);
            if ($current === null || $current->status !== 'active') {
                return;
            }
            $today = now()->toDateString();
            $window = $this->calendar->window($organization->id, $current->id, $today, $current->fiscalYearStartMonth);
            if ($window !== null) {
                $this->calendar->ensureWindow($organization->id, $current->id, $window);
            }
        });
    }

    /** @return list<LegalEntitySummary> */
    public function all(Organization $organization): array
    {
        return $this->entities->forOrganization($organization->id);
    }

    /** @return array{name: string, verified: bool} the country rules the entity follows */
    public function rules(LegalEntitySummary $entity): array
    {
        $pack = $this->packs->find($entity->packCode);

        return ['name' => $pack->name ?? $entity->packCode, 'verified' => $pack->verified ?? false];
    }
}
