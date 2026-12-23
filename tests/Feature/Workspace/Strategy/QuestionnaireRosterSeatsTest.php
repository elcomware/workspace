<?php

use Illuminate\Validation\ValidationException;
use Modules\Performance\Support\QuestionnaireRosterSeats;

it('only confirms the frozen reviewer seats and never borrows a membership', function (): void {
    $service = new QuestionnaireRosterSeats;
    $manager = ['role' => 'manager', 'performance' => '100', 'development' => '0'];
    $peer = ['role' => 'peer', 'performance' => '0', 'development' => '0'];
    $self = ['role' => 'self', 'performance' => '100', 'development' => '0'];
    $accounts = [10 => 110, 20 => 120, 30 => 130, 40 => 110, 50 => 120];

    expect($service->seats([$manager], 'employee', 10, 20, ['manager_id' => 20], $accounts))->toBe([
        ['role' => 'manager', 'reviewer_employee_id' => 20, 'reviewer_membership_id' => 120, 'performance_weight' => '100', 'development_weight' => '0'],
    ])->and($service->seats([$self], 'employee', 10, null, [], $accounts)[0]['reviewer_membership_id'])->toBe(110)
        ->and(array_column($service->seats([$peer, $manager], 'team', null, 20, ['manager_id' => 20, 'peer_id' => 30], $accounts), 'role'))->toBe(['manager', 'peer'])
        ->and($service->seats([$manager], 'unit', null, null, ['manager_id' => 20, 'override_reason' => 'Confirmed replacement'], $accounts)[0]['reviewer_membership_id'])->toBe(120);

    expect($service->seats([$self], 'team', null, null, ['self_id' => 10], $accounts, [10, 20])[0]['reviewer_membership_id'])->toBe(110);
    expect(fn () => $service->seats([$self], 'team', null, null, ['self_id' => 30], $accounts, [10, 20]))->toThrow(ValidationException::class);

    foreach ([
        [[$manager], 'employee', 10, 20, ['manager_id' => 20, 'peer_id' => 30]],
        [[$manager], 'employee', 10, 20, ['manager_id' => 30]],
        [[$manager], 'employee', 10, 20, ['manager_id' => 40, 'override_reason' => 'Alias']],
        [[$manager, $peer], 'organization', null, 20, ['manager_id' => 20, 'peer_id' => 50]],
        [[$self], 'organization', null, null, []],
        [[$peer], 'team', null, null, ['peer_id' => 99]],
        [[$manager, $peer], 'team', null, 20, ['manager_id' => 20]],
    ] as [$rules, $kind, $employee, $suggestion, $requested]) {
        expect(fn () => $service->seats($rules, $kind, $employee, $suggestion, $requested, $accounts))->toThrow(ValidationException::class);
    }
});
