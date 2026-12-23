<?php

use Modules\Delivery\Services\PersonalWork\LocalTodoTiming;

it('keeps a date-only event free of UTC instants', function () {
    expect(LocalTodoTiming::resolve('2027-03-14', 'America/New_York', null, null))->toBe([
        'start_at' => null, 'end_at' => null, 'adjusted' => false,
    ]);
});

it('shifts the entire timed slot past a DST gap without changing future local schedules', function () {
    expect(LocalTodoTiming::resolve('2027-03-14', 'America/New_York', '02:15', '02:45'))->toBe([
        'start_at' => '2027-03-14T07:15:00+00:00', 'end_at' => '2027-03-14T07:45:00+00:00', 'adjusted' => true,
    ])->and(LocalTodoTiming::resolve('2027-03-15', 'America/New_York', '02:15', '02:45'))->toBe([
        'start_at' => '2027-03-15T06:15:00+00:00', 'end_at' => '2027-03-15T06:45:00+00:00', 'adjusted' => false,
    ]);
});

it('selects the earlier offset in a repeated autumn hour', function () {
    expect(LocalTodoTiming::resolve('2027-11-07', 'America/New_York', '01:15', '01:45'))->toBe([
        'start_at' => '2027-11-07T05:15:00+00:00', 'end_at' => '2027-11-07T05:45:00+00:00', 'adjusted' => true,
    ]);
});

it('rejects invalid zones and incomplete or reversed local times', function () {
    expect(fn () => LocalTodoTiming::resolve('2027-01-01', 'bad', null, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LocalTodoTiming::resolve('2027-01-01', 'UTC', '10:00', null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LocalTodoTiming::resolve('2027-01-01', 'UTC', '11:00', '10:00'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LocalTodoTiming::resolve('2027-01-01', 'UTC', '10:75', '11:00'))->toThrow(InvalidArgumentException::class);
});
