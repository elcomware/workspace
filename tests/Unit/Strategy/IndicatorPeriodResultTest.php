<?php

use Modules\Strategy\Services\IndicatorPeriodResult;

it('reduces complete ratio windows from raw counts, not rounded percentages', function () {
    $rows = [
        ['start' => '2026-01-01', 'end' => '2026-01-31', 'actual' => '90.000000', 'numerator' => '9', 'denominator' => '10', 'reducer' => 'ratio'],
        ['start' => '2026-02-01', 'end' => '2026-02-28', 'actual' => '50.000000', 'numerator' => '45', 'denominator' => '90', 'reducer' => 'ratio'],
        ['start' => '2026-03-01', 'end' => '2026-03-31', 'actual' => null, 'numerator' => null, 'denominator' => null, 'reducer' => 'ratio'],
    ];
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-03-15'))->toBe('54.000000');
    expect(IndicatorPeriodResult::actual($rows, 'Total', '2026-01-01', '2026-03-31', '2026-04-01'))->toBeNull();
    expect(IndicatorPeriodResult::actual($rows, 'Latest', '2026-01-15', '2026-03-31', '2026-03-15'))->toBeNull();
    $rows[2]['actual'] = '25.000000';
    $rows[2]['reducer'] = 'latest';
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-04-01'))->toBeNull();
});

it('retains true zero and exact decimal scalar reduction', function () {
    $rows = [
        ['start' => '2026-01-01', 'end' => '2026-01-01', 'actual' => '0.100001', 'numerator' => null, 'denominator' => null, 'reducer' => 'latest'],
        ['start' => '2026-02-01', 'end' => '2026-02-01', 'actual' => '0.000000', 'numerator' => null, 'denominator' => null, 'reducer' => 'latest'],
    ];
    expect(IndicatorPeriodResult::actual($rows, 'Latest', '2026-01-01', '2026-03-31', '2026-04-01'))->toBe('0.000000');
    expect(IndicatorPeriodResult::actual($rows, 'Total', '2026-01-01', '2026-03-31', '2026-04-01'))->toBe('0.100001');
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-04-01'))->toBe('0.050001');
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-04-01', '2026-06-30', '2026-06-30'))->toBeNull();
});

it('retains the original observation weights and refuses incompatible scalar data', function () {
    $rows = [
        ['start' => '2026-01-01', 'end' => '2026-01-31', 'actual' => '50.000000', 'numerator' => null, 'denominator' => null, 'reducer' => 'average', 'scalar_count' => 2, 'scalar_sum' => '100.000000'],
        ['start' => '2026-02-15', 'end' => '2026-02-15', 'actual' => '20.000000', 'numerator' => null, 'denominator' => null, 'reducer' => 'latest', 'scalar_count' => 1, 'scalar_sum' => '20.000000'],
    ];
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-04-01'))->toBe('40.000000');
    expect(IndicatorPeriodResult::actual($rows, 'Total', '2026-01-01', '2026-03-31', '2026-04-01'))->toBeNull();
    $rows[0]['reducer'] = 'sum';
    $rows[0]['actual'] = '100.000000';
    expect(IndicatorPeriodResult::actual($rows, 'Total', '2026-01-01', '2026-03-31', '2026-04-01'))->toBe('120.000000');
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-04-01'))->toBeNull();
    $rows[0]['reducer'] = 'latest';
    expect(IndicatorPeriodResult::actual($rows, 'Average', '2026-01-01', '2026-03-31', '2026-04-01'))->toBeNull();
});

it('returns the exact selected row indexes alongside a result', function () {
    $rows = [
        ['start' => '2026-01-01', 'end' => '2026-01-01', 'actual' => '30.000000', 'numerator' => null, 'denominator' => null, 'reducer' => 'latest'],
        ['start' => '2026-02-01', 'end' => '2026-02-01', 'actual' => '0.000000', 'numerator' => null, 'denominator' => null, 'reducer' => 'latest'],
        ['start' => '2026-03-01', 'end' => '2026-03-31', 'actual' => null, 'numerator' => null, 'denominator' => null, 'reducer' => 'latest'],
    ];
    expect(IndicatorPeriodResult::resolved($rows, 'Latest', '2026-01-01', '2026-03-31', '2026-03-15'))->toBe(['actual' => '0.000000', 'selected' => [1]])
        ->and(IndicatorPeriodResult::resolved($rows, 'Average', '2026-01-01', '2026-03-31', '2026-03-15'))->toBe(['actual' => '15.000000', 'selected' => [0, 1]])
        ->and(IndicatorPeriodResult::resolved($rows, 'Total', '2026-01-01', '2026-03-31', '2026-03-31'))->toBe(['actual' => null, 'selected' => []]);
});
