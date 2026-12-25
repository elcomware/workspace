import assert from 'node:assert/strict';
import test from 'node:test';
import {
    mondayOf,
    periodDays,
    monthGroups,
    shiftPeriod,
    campaignSpan,
    sourceBarWidth,
} from '../../Modules/Marketing/resources/js/Pages/marketing/calendar-window.ts';

await test('campaign calendar begins on Monday and rolls across years', () => {
    assert.equal(mondayOf('2026-12-25'), '2026-12-21');
    assert.equal(mondayOf('2026-12-27'), '2026-12-21');
    const dates = periodDays('2026-12-21');
    assert.equal(dates.length, 14);
    assert.equal(dates.at(-1), '2027-01-03');
    assert.equal(shiftPeriod('2026-12-21', 1), '2027-01-04');
    assert.equal(shiftPeriod('2026-12-21', -1), '2026-12-07');
});

await test('single target dates stay points and do not invent a duration', () => {
    assert.deepEqual(campaignSpan('2026-12-24', null, '2026-12-21'), {
        start: 3,
        length: 1,
    });
    assert.deepEqual(campaignSpan('2026-12-24', '2026-12-24', '2026-12-21'), {
        start: 3,
        length: 1,
    });
});

await test('multi-day campaigns have inclusive endpoints and clamp to visible days', () => {
    assert.deepEqual(campaignSpan('2026-12-19', '2026-12-23', '2026-12-21'), {
        start: 0,
        length: 3,
    });
    assert.deepEqual(campaignSpan('2027-01-02', '2027-01-10', '2026-12-21'), {
        start: 12,
        length: 2,
    });
    assert.equal(campaignSpan('2026-12-01', '2026-12-20', '2026-12-21'), null);
    assert.equal(campaignSpan('2027-01-04', null, '2026-12-21'), null);
    assert.equal(campaignSpan('2026-12-24', '2026-12-20', '2026-12-21'), null);
});

await test('source bars use the highest genuine enquiry count and preserve zero', () => {
    assert.equal(sourceBarWidth(0, 0), 0);
    assert.equal(sourceBarWidth(0, 10), 0);
    assert.equal(sourceBarWidth(5, 10), 50);
    assert.equal(sourceBarWidth(12, 12), 100);
});

await test('month header groups account for every visible date across a year boundary', () => {
    assert.deepEqual(monthGroups(periodDays('2026-12-21')), [
        { first: '2026-12-21', start: 0, length: 11 },
        { first: '2027-01-01', start: 11, length: 3 },
    ]);
});
