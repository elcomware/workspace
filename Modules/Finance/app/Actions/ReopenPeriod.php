<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\FiscalPeriodEvent;

/** Opens a closed period again. Needs a reason, which stays in the period's history. */
final class ReopenPeriod
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, FiscalPeriod $period, string $reason): FiscalPeriod
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Say why this period is being reopened (at least a few words).']);
        }

        return DB::transaction(function () use ($organization, $actor, $period, $reason): FiscalPeriod {
            $locked = FiscalPeriod::query()->where('organization_id', $organization->id)->whereKey($period->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'closed') {
                throw ValidationException::withMessages(['period' => 'This period is already open.']);
            }
            $locked->forceFill(['status' => 'open', 'closed_by' => null, 'closed_at' => null])->save();
            FiscalPeriodEvent::create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $locked->legal_entity_id,
                'period_id' => $locked->id,
                'action' => 'reopened',
                'actor_id' => $actor->id,
                'reason' => mb_substr($reason, 0, 500),
            ]);
            $this->audit->record($organization, $actor, 'finance.period.reopened', 'fiscal_period', $locked->id, ['reason' => $reason]);

            return $locked;
        });
    }
}
