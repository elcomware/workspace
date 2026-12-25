import { test } from 'node:test';
import assert from 'node:assert/strict';
import { makeFormatter } from '../../resources/js/lib/format.ts';

await test('exact decimal string money preserves large amounts and currency scale in both languages', () => {
    const en = makeFormatter('en-GB');
    const fr = makeFormatter('fr-FR');
    const digits = (value) => value.replace(/[^0-9]/g, '');
    for (const f of [en, fr]) {
        assert.equal(
            digits(f.money('9999999999999999.0000', 'XOF', 0)),
            '9999999999999999',
        );
        assert.equal(
            digits(f.money('99999999999999.9900', 'EUR', 2)),
            '9999999999999999',
        );
        assert.equal(digits(f.money('100.1250', 'KWD', 3)), '100125');
        assert.equal(f.money('1000.0000', 'XOF', 0), f.money(1000, 'XOF', 0));
        assert.equal(f.money('invalid', 'XOF', 0), '—');
    }
    assert.notEqual(en.money('100.25', 'EUR', 2), fr.money('100.25', 'EUR', 2));
});
