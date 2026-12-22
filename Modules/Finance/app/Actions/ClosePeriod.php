<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\FiscalPeriodEvent;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\LedgerReports;
use Modules\Finance\Services\ReportCurrencyMismatch;

/** Closes a fiscal period once it is clean: no drafts left and the trial balance balances. */
final class ClosePeriod
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly LedgerReports $reports,
    ) {}

    /** @return list<string> what stops this period from closing, in plain words */
    public function problems(FiscalPeriod $period): array
    {
        $problems = [];
        if ($period->status !== 'open') {
            return ['This period is already closed.'];
        }
        $drafts = JournalEntry::query()->where('organization_id', $period->organization_id)->where('legal_entity_id', $period->legal_entity_id)
            ->where('period_id', $period->id)->where('status', 'draft')->count();
        if ($drafts > 0) {
            $problems[] = $drafts === 1 ? 'One draft entry is still waiting to be posted or discarded.' : $drafts.' draft entries are still waiting to be posted or discarded.';
        }
        try {
            $trial = $this->reports->trialBalance($period->organization_id, $period->legal_entity_id, $period->ends->toDateString(), $period->starts->toDateString());
        } catch (ReportCurrencyMismatch $issue) {
            return [...$problems, $issue->getMessage()];
        }
        if (! $trial['balanced']) {
            $problems[] = 'The trial balance does not balance, so the books need to be checked before closing.';
        }

        return $problems;
    }

    public function handle(Organization $organization, Membership $actor, FiscalPeriod $period): FiscalPeriod
    {
        return DB::transaction(function () use ($organization, $actor, $period): FiscalPeriod {
            $locked = FiscalPeriod::query()->where('organization_id', $organization->id)->whereKey($period->id)->lockForUpdate()->firstOrFail();
            $problems = $this->problems($locked);
            if ($problems !== []) {
                throw ValidationException::withMessages(['period' => implode(' ', $problems)]);
            }
            $locked->forceFill(['status' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now()])->save();
            FiscalPeriodEvent::create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $locked->legal_entity_id,
                'period_id' => $locked->id,
                'action' => 'closed',
                'actor_id' => $actor->id,
            ]);
            $this->audit->record($organization, $actor, 'finance.period.closed', 'fiscal_period', $locked->id, ['starts' => $locked->starts->toDateString(), 'ends' => $locked->ends->toDateString()]);

            return $locked;
        });
    }
}
