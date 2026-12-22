<?php

namespace Modules\Access\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYearWindow;
use Modules\Access\Services\Contracts\DatabaseAccountingYears;

final class EntityAccountingCalendarReadModel
{
    public function __construct(private readonly DatabaseAccountingYears $years) {}

    /**
     * @param  list<LegalEntitySummary>  $entities
     * @return array<int, array{state:'unconfirmed'|'unavailable'|'confirmed'|'projected',current:?AccountingYearWindow,scheduled:?AccountingYearWindow}>
     */
    public function forEntities(int $orgId, array $entities, string $date): array
    {
        $adjacent = $this->years->adjacent($orgId, array_map(static fn (LegalEntitySummary $entity): int => $entity->id, $entities), $date);
        $answer = [];
        foreach ($entities as $entity) {
            $windows = $adjacent[$entity->id] ?? null;
            $past = $windows['past'] ?? null;
            $future = $windows['future'] ?? null;
            $current = match (true) {
                $past === null => null,
                $date <= $past->end => $past,
                ! ($windows['hasFuture'] ?? false) => DatabaseAccountingYears::projectSupported($date, $past->startMonth),
                default => null,
            };
            $answer[$entity->id] = [
                'state' => match (true) {
                    $windows === null => 'unconfirmed',
                    $current === null => 'unavailable',
                    $current->confirmed => 'confirmed',
                    default => 'projected',
                },
                'current' => $current,
                'scheduled' => $future,
            ];
        }

        return $answer;
    }
}
