<?php

use Modules\Delivery\Services\PersonalWork\RecurrenceRule;

it('anchors weekly intervals to ISO week and excludes dates before the anchor', function () {
    $rule = new RecurrenceRule('2026-12-23', 'weekly', 2, [1, 3, 5]);
    expect($rule->dates('2026-12-23', '2027-01-13', 20))->toBe([
        '2026-12-23', '2026-12-25', '2027-01-04', '2027-01-06', '2027-01-08',
    ]);
});

it('skips invalid monthly dates without drifting the original day', function () {
    $rule = new RecurrenceRule('2027-01-31', 'monthly', 1, [], 31, 'skip');
    expect($rule->dates('2027-01-31', '2027-05-31', 20))->toBe(['2027-01-31', '2027-03-31', '2027-05-31']);
});

it('clamps monthly dates explicitly and includes leap day', function () {
    $rule = new RecurrenceRule('2028-01-30', 'monthly', 1, [], 30, 'last_day');
    expect($rule->dates('2028-01-30', '2028-04-30', 20))->toBe(['2028-01-30', '2028-02-29', '2028-03-30', '2028-04-30']);
});

it('counts actual occurrences and respects inclusive end date', function () {
    $rule = new RecurrenceRule('2027-01-31', 'monthly', 1, [], 31, 'skip', count: 2);
    expect($rule->dates('2027-01-31', '2027-12-31', 20))->toBe(['2027-01-31', '2027-03-31'])
        ->and($rule->dates('2027-04-01', '2027-12-31', 20, 2))->toBe([]);
    $daily = new RecurrenceRule('2027-01-01', 'daily', 2, until: '2027-01-05');
    expect($daily->dates('2027-01-01', '2027-01-30', 20))->toBe(['2027-01-01', '2027-01-03', '2027-01-05']);
});

it('rejects invalid dates and irrelevant recurrence qualifiers', function () {
    expect(fn () => new RecurrenceRule('2027-02-30', 'once'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new RecurrenceRule('2027-01-01', 'daily', 1, [1]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new RecurrenceRule('2027-01-01', 'weekly', 1, []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new RecurrenceRule('2027-01-01', 'monthly', 1, [], 32))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new RecurrenceRule('2027-01-01', 'daily', 1, [], null, 'skip', '2027-01-09', 3))->toThrow(InvalidArgumentException::class);
});

it('bounds the date range and emitted results', function () {
    $rule = new RecurrenceRule('2027-01-01', 'daily');
    expect($rule->dates('2027-01-01', '2027-01-10', 3))->toBe(['2027-01-01', '2027-01-02', '2027-01-03'])
        ->and(fn () => $rule->dates('2027-01-01', '2028-02-01', 10))->toThrow(InvalidArgumentException::class);
});
