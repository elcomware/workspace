<?php

use Modules\Delivery\Services\EarnedValue;

it('calculates value and forecasts using cumulative cost efficiency', function () {
    $v = EarnedValue::metrics(1000, 500, 400, 320);
    expect($v)->toMatchArray(['spi' => 0.8, 'cpi' => 1.25, 'sv' => -100.0, 'cv' => 80.0, 'eac' => 800.0, 'etc' => 480.0, 'vac' => 200.0]);
    expect(EarnedValue::metrics(1000, 0, 0, 0))->toMatchArray(['spi' => null, 'cpi' => null, 'eac' => null, 'etc' => null, 'vac' => null]);
});

it('withholds cost forecasts until actual cost and earned value both reach five percent', function () {
    foreach ([[49.99, 100], [100, 49.99], [0, 0]] as [$earned, $actual]) {
        expect(EarnedValue::metrics(1000, 100, $earned, $actual))->toMatchArray(['cpi' => null, 'eac' => null, 'etc' => null, 'vac' => null]);
    }
    expect(EarnedValue::metrics(1000, 100, 50, 50))->toMatchArray(['spi' => 0.5, 'cpi' => 1.0, 'vac' => 0.0]);
});
