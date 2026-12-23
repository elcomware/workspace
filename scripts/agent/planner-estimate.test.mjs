import assert from 'node:assert/strict';
import test from 'node:test';
import {
    plannerEstimate,
    startingPrice,
} from '../../resources/js/pages/site/lib/planner-estimate.ts';

await test('whole positive FCFA amounts are the only displayable starting prices', () => {
    for (const value of [
        0,
        -10,
        null,
        undefined,
        '3000',
        12.5,
        NaN,
        Infinity,
        Number.MAX_SAFE_INTEGER + 1,
    ]) {
        assert.equal(startingPrice(value), null);
    }
    assert.equal(startingPrice(3000), 3000);
});

await test('a missing price suppresses the total for all selected offers', () => {
    assert.equal(plannerEstimate([]), null);
    assert.equal(plannerEstimate([0]), null);
    assert.equal(plannerEstimate([200, 0]), null);
    assert.equal(plannerEstimate([undefined, 800]), null);
    assert.equal(plannerEstimate([1500, 3000]), 4500);
    assert.equal(plannerEstimate([Number.MAX_SAFE_INTEGER, 1]), null);
});
