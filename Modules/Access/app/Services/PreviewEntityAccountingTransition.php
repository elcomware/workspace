<?php

namespace Modules\Access\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYearEvidence;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\Numbering\FiscalReferenceEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Tag;
use Modules\Access\Services\Contracts\DatabaseAccountingYears;

final class PreviewEntityAccountingTransition
{
    /** @param iterable<AccountingYearEvidence> $evidence */
    public function __construct(
        private readonly DatabaseAccountingYears $years,
        private readonly FiscalReferenceEvidence $references,
        #[Tag(AccountingYearEvidence::TAG)]
        private readonly iterable $evidence,
    ) {}

    public function baselineConflict(int $orgId, int $entityId, AccountingYearWindow $candidate): bool
    {
        foreach ($this->evidence as $source) {
            if ($source->conflictsWithBaseline($orgId, $entityId, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{candidate:AccountingYearWindow,confirmed:?AccountingYearWindow,current:?AccountingYearWindow,baselineConflict:bool,preview:?array{first:AccountingYearWindow,next:AccountingYearWindow,sameReferenceYear:bool,hasFutureEvidence:bool,hasFiscalCounters:bool}}
     */
    public function state(int $orgId, LegalEntitySummary $entity, string $today, ?int $startMonth): array
    {
        $confirmed = $this->years->baseline($orgId, $entity->id);
        $candidate = DatabaseAccountingYears::project($today, $entity->fiscalYearStartMonth);
        $current = $this->years->resolve($orgId, $entity->id, $today);
        $preview = null;
        if ($current !== null && $startMonth !== null && $startMonth !== $current->startMonth) {
            $firstDay = CarbonImmutable::parse($current->end)->addDay();
            $nextRegular = $firstDay->setMonth($startMonth)->startOfMonth();
            if ($nextRegular <= $firstDay) {
                $nextRegular = $nextRegular->addYear();
            }
            $first = new AccountingYearWindow($firstDay->toDateString(), $nextRegular->subDay()->toDateString(), $startMonth, false);
            $next = DatabaseAccountingYears::project($nextRegular->toDateString(), $startMonth);
            $hasFutureEvidence = false;
            foreach ($this->evidence as $source) {
                if ($source->hasRecordsFrom($orgId, $entity->id, $first->start)) {
                    $hasFutureEvidence = true;
                    break;
                }
            }
            $preview = [
                'first' => $first, 'next' => $next,
                'sameReferenceYear' => substr($first->start, 0, 4) === substr($next->start, 0, 4),
                'hasFutureEvidence' => $hasFutureEvidence,
                'hasFiscalCounters' => $this->references->hasCounter($orgId, $entity->id, [$first->start, $next->start]),
            ];
        }

        return [
            'candidate' => $candidate,
            'confirmed' => $confirmed,
            'current' => $current,
            'baselineConflict' => $confirmed === null && $this->baselineConflict($orgId, $entity->id, $candidate),
            'preview' => $preview,
        ];
    }
}
