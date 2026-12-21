<?php

namespace Modules\Delivery\Services;

use DomainException;

/** Calendar days. Finishes are exclusive in the network, inclusive on screen. */
final class CriticalPath
{
    /** @param array<int,array{start:int,duration:int}> $jobs
     * @param  list<array{from:int,to:int,type:string,lag:int}>  $edges
     * @return array<int,array{start:int,end:int,float:int}>
     */
    public function schedule(array $jobs, array $edges): array
    {
        $starts = $degree = $out = [];
        foreach ($jobs as $i => $job) {
            $starts[$i] = $job['start'];
            $degree[$i] = 0;
            $out[$i] = [];
        }
        foreach ($edges as $edge) {
            ['from' => $i,'to' => $j,'type' => $type,'lag' => $lag] = $edge;
            $offset = match ($type) {
                'FS' => $jobs[$i]['duration'],
                'SS' => 0,
                'FF' => $jobs[$i]['duration'] - $jobs[$j]['duration'],
                'SF' => -$jobs[$j]['duration'],
                default => throw new DomainException('Unknown dependency')
            };
            $out[$i][] = [$j, $lag + $offset];
            $degree[$j]++;
        }
        $queue = array_keys($degree, 0, true);
        $order = [];
        $finish = PHP_INT_MIN;
        while ($queue !== []) {
            $i = array_pop($queue);
            $order[] = $i;
            $finish = max($finish, $starts[$i] + $jobs[$i]['duration']);
            foreach ($out[$i] as [$j,$offset]) {
                $starts[$j] = max($starts[$j], $starts[$i] + $offset);
                if (--$degree[$j] === 0) {
                    $queue[] = $j;
                }
            }
        }
        if (count($order) !== count($jobs)) {
            throw new DomainException('Circular schedule');
        }
        $latest = $result = [];
        foreach (array_reverse($order) as $i) {
            $duration = $jobs[$i]['duration'];
            $latest[$i] = $finish - $duration;
            foreach ($out[$i] as [$j,$offset]) {
                $latest[$i] = min($latest[$i], $latest[$j] - $offset);
            }
            $result[$i] = ['start' => $starts[$i], 'end' => $starts[$i] + $duration - 1, 'float' => $latest[$i] - $starts[$i]];
        }

        return $result;
    }
}
