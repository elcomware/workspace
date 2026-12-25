<?php

use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\CheckoutRequest;

it('converts canonical accepted four-place amounts exactly using the frozen currency scale', function () {
    foreach ([
        ['15000.0000', 0, 15000],
        ['0.1000', 1, 1],
        ['1.2300', 2, 123],
        ['0.0100', 2, 1],
        ['1.2340', 3, 1234],
        ['0.0010', 3, 1],
        ['1.2345', 4, 12345],
        ['0.0001', 4, 1],
        ['9007199254740991.0000', 0, 9_007_199_254_740_991],
        ['90071992547409.9100', 2, 9_007_199_254_740_991],
        ['9007199254740.9910', 3, 9_007_199_254_740_991],
        ['900719925474.0991', 4, 9_007_199_254_740_991],
    ] as [$accepted, $scale, $expected]) {
        $amountMinor = CheckoutMinorUnits::fromAcceptedDecimal($accepted, $scale);
        expect($amountMinor)->toBe($expected)
            ->and((new CheckoutRequest('order_opaqueReference', $amountMinor, 'EUR'))->amountMinor)->toBe($expected);
    }
});

it('rejects malformed, unrepresentable, nonpositive or overflowing accepted amounts rather than rounding or coercing', function () {
    foreach ([
        ['0.0000', 0], ['0.0000', 4], ['-1.0000', 2],
        ['1.0001', 0], ['1.0100', 0], ['1.0100', 1], ['1.2340', 2], ['1.2345', 3],
        ['1.0000', -1], ['1.0000', 5], ['1.0000', '2'], ['1.0000', 2.0], ['1.0000', true], ['1.0000', null],
        [1, 2], [1.23, 2], [true, 2], [null, 2],
        ['1', 2], ['1.23', 2], ['1.23000', 2], ['01.2300', 2], ['+1.2300', 2],
        ['1,2300', 2], ['1e2', 2], [' 1.2300', 2], ["1.2300\n", 2],
        ['9007199254740992.0000', 0], ['90071992547409.9200', 2],
        ['9007199254740.9920', 3], ['900719925474.0992', 4], [str_repeat('9', 101).'.0000', 2],
    ] as [$accepted, $scale]) {
        expect(fn () => CheckoutMinorUnits::fromAcceptedDecimal($accepted, $scale))
            ->toThrow(InvalidArgumentException::class, 'Invalid accepted checkout amount.');
    }
});
