<?php

namespace Modules\Performance\Services;

use InvalidArgumentException;

/** Counts one individual target per explicit review cohort; never derives ratings. */
final class TalentMatrixCounts
{
    private const BANDS = ['low', 'middle', 'high'];

    /**
     * Internal inputs only: scoped latest publication per target from DB, not a request.
     *
     * @param  list<array{employee:int,published:bool,policy:int|null,placement:array<string,mixed>|null}>  $rows
     * @return array{targets:int,released:int,unreleased:int,classified:int,unclassified:int,unboundPolicy:int,policies:list<array{policy:int,classified:int,unclassified:int,cells:array<string,array<string,int>>}>}
     */
    public function count(array $rows): array
    {
        $seen = [];
        $released = $classified = $unbound = 0;
        $groups = [];
        foreach ($rows as $row) {
            $id = $row['employee'];
            if ($id < 1 || isset($seen[$id])) {
                throw new InvalidArgumentException('The review cohort must contain distinct individual subjects.');
            }
            $seen[$id] = true;
            if (! $row['published']) {
                continue;
            }
            $released++;
            $policy = $row['policy'];
            if ($policy === null || $policy < 1) {
                $unbound++;

                continue;
            }
            $groups[$policy] ??= ['policy' => $policy, 'classified' => 0, 'unclassified' => 0,
                'cells' => array_fill_keys(self::BANDS, array_fill_keys(self::BANDS, 0))];
            $placement = $row['placement'];
            if ($placement === null || count($placement) !== 2
                || ! in_array($placement['performance'] ?? null, self::BANDS, true)
                || ! in_array($placement['development'] ?? null, self::BANDS, true)) {
                $groups[$policy]['unclassified']++;

                continue;
            }
            $groups[$policy]['cells'][$placement['development']][$placement['performance']]++;
            $groups[$policy]['classified']++;
            $classified++;
        }
        ksort($groups);

        return ['targets' => count($seen), 'released' => $released, 'unreleased' => count($seen) - $released,
            'classified' => $classified, 'unclassified' => $released - $classified,
            'unboundPolicy' => $unbound, 'policies' => array_values($groups)];
    }
}
