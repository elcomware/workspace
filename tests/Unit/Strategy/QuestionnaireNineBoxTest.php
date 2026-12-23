<?php

use Modules\Performance\Support\QuestionnaireNineBox;

it('uses exact configured boundaries for descriptive individual placement only', function (): void {
    $tool = new QuestionnaireNineBox;
    $policy = ['performance' => ['middle' => '30', 'high' => '66.666667'], 'development' => ['middle' => '20', 'high' => '50']];
    expect($tool->describe('employee', ['performance' => '200/3', 'development' => '50'], $policy))->toBe(['performance' => 'middle', 'development' => 'high'])
        ->and($tool->describe('employee', ['performance' => '66.666667', 'development' => '20'], $policy))->toBe(['performance' => 'high', 'development' => 'middle'])
        ->and($tool->describe('employee', ['performance' => '0', 'development' => '0'], $policy))->toBe(['performance' => 'low', 'development' => 'low'])
        ->and($tool->describe('employee', ['performance' => '0', 'development' => null], $policy))->toBeNull()
        ->and($tool->describe('employee', ['performance' => '0', 'development' => '0'], ['performance' => $policy['performance']]))->toBeNull()
        ->and($tool->describe('team', ['performance' => '100', 'development' => '100'], $policy))->toBeNull()
        ->and($tool->describe('unit', ['performance' => '100', 'development' => '100'], $policy))->toBeNull()
        ->and($tool->describe('organization', ['performance' => '100', 'development' => '100'], $policy))->toBeNull();
});
