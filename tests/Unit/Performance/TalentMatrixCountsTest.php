<?php

use Modules\Performance\Services\TalentMatrixCounts;

it('counts each published individual once and partitions unlike scoring policies', function () {
    $matrix = (new TalentMatrixCounts)->count([
        ['employee' => 1, 'published' => true, 'policy' => 10, 'placement' => ['performance' => 'high', 'development' => 'middle']],
        ['employee' => 2, 'published' => true, 'policy' => 10, 'placement' => ['performance' => 'high', 'development' => 'middle']],
        ['employee' => 3, 'published' => true, 'policy' => 10, 'placement' => null],
        ['employee' => 4, 'published' => false, 'policy' => null, 'placement' => null],
        ['employee' => 5, 'published' => true, 'policy' => 11, 'placement' => ['performance' => 'high', 'development' => 'middle']],
        ['employee' => 6, 'published' => true, 'policy' => null, 'placement' => ['performance' => 'high', 'development' => 'high']],
    ]);
    expect($matrix['targets'])->toBe(6)->and($matrix['released'])->toBe(5)
        ->and($matrix['unreleased'])->toBe(1)->and($matrix['classified'])->toBe(3)
        ->and($matrix['unclassified'])->toBe(2)->and($matrix['unboundPolicy'])->toBe(1)
        ->and($matrix['policies'][0]['cells']['middle']['high'])->toBe(2)
        ->and($matrix['policies'][0]['unclassified'])->toBe(1)
        ->and($matrix['policies'][1]['cells']['middle']['high'])->toBe(1)
        ->and($matrix['policies'][0]['cells']['low']['low'])->toBe(0);
});

it('does not classify an unknown or invalid band into the lowest cell', function () {
    $matrix = (new TalentMatrixCounts)->count([
        ['employee' => 1, 'published' => true, 'policy' => 10, 'placement' => ['performance' => 'low', 'development' => 'low']],
        ['employee' => 2, 'published' => true, 'policy' => 10, 'placement' => ['performance' => 'low', 'development' => null]],
        ['employee' => 3, 'published' => true, 'policy' => 10, 'placement' => ['performance' => 'none', 'development' => 'low']],
    ]);
    expect($matrix['classified'])->toBe(1)->and($matrix['unclassified'])->toBe(2)
        ->and($matrix['policies'][0]['cells']['low']['low'])->toBe(1);
    expect((new TalentMatrixCounts)->count([])['targets'])->toBe(0);
});

it('fails closed on duplicate individual targets and does not count a second placement', function () {
    $row = ['employee' => 1, 'published' => true, 'policy' => 1, 'placement' => ['performance' => 'middle', 'development' => 'high']];
    expect(fn () => (new TalentMatrixCounts)->count([$row, $row]))->toThrow(InvalidArgumentException::class);
});
