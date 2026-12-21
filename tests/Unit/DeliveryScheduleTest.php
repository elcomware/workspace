<?php

use Modules\Delivery\Services\CriticalPath;

it('honours inclusive dates and signed lags', function (string $type, int $lag, int $offset) {
    $result = (new CriticalPath)->schedule([['start' => 10, 'duration' => 4], ['start' => 0, 'duration' => 2]], [['from' => 0, 'to' => 1, 'type' => $type, 'lag' => $lag]]);
    expect($result[1]['start'])->toBe(10 + $offset)->and($result[1]['end'])->toBe(11 + $offset);
})->with([['FS', 1, 5], ['SS', -1, -1], ['FF', 1, 3], ['SF', 2, 0]]);

it('computes float on both branches before a join', function () {
    $result = (new CriticalPath)->schedule(array_map(fn ($d) => ['start' => 0, 'duration' => $d], [3, 1, 2]), array_map(fn ($i) => ['from' => $i, 'to' => 2, 'type' => 'FS', 'lag' => 0], [0, 1]));
    expect(array_column($result, 'float'))->toBe([0, 0, 2])->and($result[2]['end'])->toBe(4);
});

it('rejects cycles', fn () => (new CriticalPath)->schedule([['start' => 0, 'duration' => 1]], [['from' => 0, 'to' => 0, 'type' => 'SS', 'lag' => 0]]))->throws(DomainException::class);
