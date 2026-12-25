import assert from 'node:assert/strict';
import test from 'node:test';
import {
    calendarOrigin,
    calendarReturnUrl,
    classifyTiming,
    layoutTimed,
    visibleHours,
} from '../../resources/js/pages/dashboard/calendar-logic.ts';

const entry = (
    key,
    date,
    startUtc,
    endUtc,
    timezone = 'UTC',
    kind = 'personal',
) => ({ key, date, startUtc, endUtc, timezone, kind });
void test('origin only preserves known My work preferences and never an external destination', () => {
    const origin = calendarOrigin(
        new URLSearchParams(
            'work_tab=assigned&work_mode=board&work_filter=overdue&work_page=2&assigned_page=5&agenda_month=2026-12&return=https://bad.invalid&goal=9&task=8',
        ),
    );
    assert.deepEqual(Object.fromEntries(origin), {
        return_work_tab: 'assigned',
        return_work_mode: 'board',
        return_work_filter: 'overdue',
        return_work_page: '2',
        return_assigned_page: '5',
        return_agenda_month: '2026-12',
    });
    const back = calendarReturnUrl('studio', origin);
    assert.equal(
        back,
        '/dashboard?view=mine&organization=studio&work_tab=assigned&work_mode=board&work_filter=overdue&work_page=2&assigned_page=5&agenda_month=2026-12',
    );
    assert.equal(
        calendarReturnUrl(
            'studio',
            new URLSearchParams(
                'return_work_tab=evil&return_work_page=10001&return_agenda_month=2026-19&url=https://bad.invalid',
            ),
        ),
        '/dashboard?view=mine&organization=studio',
    );
});
void test('pinned non-hour offset and UTC midnight crossing are local civil times', () => {
    const a = classifyTiming(
        entry(
            'a',
            '2027-01-05',
            '2027-01-04T18:30:00Z',
            '2027-01-04T19:30:00Z',
            'Asia/Kathmandu',
        ),
    );
    assert.equal(a.type, 'grid');
    assert.equal(a.start, 15);
    assert.equal(a.end, 75);
});
void test('DST wall-clock discontinuity and local overnight are listed with exact endpoints, never faked blocks', () => {
    assert.equal(
        classifyTiming(
            entry(
                'a',
                '2027-03-14',
                '2027-03-14T06:30:00Z',
                '2027-03-14T07:30:00Z',
                'America/New_York',
            ),
        ).type,
        'special',
    );
    assert.equal(
        classifyTiming(
            entry(
                'b',
                '2027-11-07',
                '2027-11-07T05:30:00Z',
                '2027-11-07T06:30:00Z',
                'America/New_York',
            ),
        ).type,
        'special',
    );
    assert.equal(
        classifyTiming(
            entry(
                'c',
                '2027-01-05',
                '2027-01-05T23:30:00Z',
                '2027-01-06T01:00:00Z',
            ),
        ).type,
        'special',
    );
    assert.equal(
        classifyTiming(entry('d', '2027-01-05', null, null)).type,
        'dated',
    );
    assert.equal(
        classifyTiming(entry('e', '2027-01-05', null, null, null, 'goal')).type,
        'dated',
    );
});
void test('overlapping slots use separate lanes and focus hours retain early and late entries', () => {
    const source = [
        entry(
            'a',
            '2027-01-05',
            '2027-01-05T09:00:00Z',
            '2027-01-05T09:45:00Z',
        ),
        entry(
            'b',
            '2027-01-05',
            '2027-01-05T09:30:00Z',
            '2027-01-05T10:00:00Z',
        ),
        entry(
            'c',
            '2027-01-05',
            '2027-01-05T10:00:00Z',
            '2027-01-05T10:30:00Z',
        ),
        entry(
            'd',
            '2027-01-05',
            '2027-01-05T00:15:00Z',
            '2027-01-05T00:30:00Z',
        ),
        entry(
            'e',
            '2027-01-05',
            '2027-01-05T23:00:00Z',
            '2027-01-05T23:45:00Z',
        ),
    ];
    const laid = layoutTimed(source);
    assert.deepEqual(
        laid
            .filter((x) => ['a', 'b', 'c'].includes(x.entry.key))
            .map((x) => [x.entry.key, x.lane, x.lanes]),
        [
            ['a', 0, 2],
            ['b', 1, 2],
            ['c', 0, 1],
        ],
    );
    assert.deepEqual(visibleHours(source, false), [8, 12]);
    assert.deepEqual(
        laid
            .filter((slot) => slot.start < 480 || slot.end > 720)
            .map((slot) => slot.entry.key),
        ['d', 'e'],
    );
    assert.deepEqual(visibleHours(source, true), [0, 24]);
    assert.deepEqual(visibleHours([], true), [0, 24]);
});
