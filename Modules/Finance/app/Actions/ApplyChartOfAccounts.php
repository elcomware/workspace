<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;

/**
 * Puts the chart of accounts of the entity's country pack into the entity's books.
 *
 * Accounts that already exist keep their id (journal lines point at them): they are matched by
 * role first, then by code, and converted. Accounts that match nothing stay as they are and are
 * reported as "outside the chart". Running it twice changes nothing the second time.
 */
final class ApplyChartOfAccounts
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly JurisdictionPacks $packs,
        private readonly AuditTrail $audit,
    ) {}

    /** @return array{created: int, updated: int, outside: list<string>} codes of the accounts outside the chart */
    public function handle(Organization $organization, int $entityId, ?Membership $actor = null): array
    {
        $entity = $this->entities->find($organization->id, $entityId);
        if (! $entity instanceof LegalEntitySummary) {
            throw ValidationException::withMessages(['entity' => 'This legal entity was not found.']);
        }
        $pack = $this->packs->accounts($entity->packCode);
        if ($pack === []) {
            throw ValidationException::withMessages(['entity' => 'There is no chart of accounts for '.$entity->country.' yet. Ask an administrator to set up the country rules.']);
        }

        $result = DB::transaction(function () use ($organization, $entity, $pack): array {
            $existing = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->orderBy('id')->lockForUpdate()->get();
            $byRole = $existing->whereNotNull('role')->keyBy('role');
            $byCode = $existing->keyBy('code');
            $kept = [];
            $idByCode = [];
            $created = 0;
            $updated = 0;

            foreach ($pack as $spec) {
                $row = ($spec->role !== null ? $byRole->get($spec->role) : null) ?? $byCode->get($spec->code);
                $attributes = [
                    'code' => $spec->code,
                    'name' => $spec->nameFr,
                    'category' => $spec->category,
                    'normal_side' => $spec->normalSide,
                    'class' => $spec->class,
                    'postable' => $spec->postable,
                    'section' => $spec->section,
                    'role' => $spec->role ?? ($row?->role),
                    'pack_code' => $entity->packCode,
                    'parent_id' => $spec->parentCode !== null ? ($idByCode[$spec->parentCode] ?? null) : null,
                ];

                if ($row instanceof LedgerAccount) {
                    if ($row->role === 'provider_clearing') {
                        throw ValidationException::withMessages(['entity' => __('Review the dedicated provider clearing account before changing the official chart.')]);
                    }
                    $holder = $byCode->get($spec->code);
                    if ($holder instanceof LedgerAccount && $holder->id !== $row->id) {
                        throw ValidationException::withMessages(['entity' => 'The account '.$holder->code.' · '.$holder->name.' already uses the code of the official account '.$spec->code.'. Rename it, then apply the chart again.']);
                    }
                    $row->fill($attributes);
                    if ($row->isDirty()) {
                        $row->save();
                        $updated++;
                    }
                } else {
                    $row = LedgerAccount::create($attributes + [
                        'organization_id' => $organization->id,
                        'legal_entity_id' => $entity->id,
                        'active' => true,
                    ]);
                    $created++;
                }
                $idByCode[$spec->code] = $row->id;
                $kept[$row->id] = true;
            }

            $outside = [];
            $pending = $existing->reject(fn (LedgerAccount $a): bool => isset($kept[$a->id]))->sortBy('id');
            foreach ($pending as $account) {
                // A sub-account added under an official account belongs to the chart.
                $inside = $account->parent_id !== null && isset($kept[$account->parent_id]);
                $kept[$account->id] = $inside;
                $wanted = $inside ? $entity->packCode : null;
                if ($account->pack_code !== $wanted) {
                    $account->forceFill(['pack_code' => $wanted])->save();
                    $updated++;
                }
                if (! $inside) {
                    $outside[] = $account->code;
                }
            }

            return ['created' => $created, 'updated' => $updated, 'outside' => $outside];
        });

        if ($result['created'] > 0 || $result['updated'] > 0) {
            $this->audit->record($organization, $actor, 'finance.chart.applied', 'legal_entity', $entity->id, $result);
        }

        return $result;
    }
}
