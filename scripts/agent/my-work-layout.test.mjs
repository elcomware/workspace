import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const source = readFileSync(
    new URL(
        '../../resources/js/pages/dashboard/personal-work.tsx',
        import.meta.url,
    ),
    'utf8',
);
const styles = readFileSync(
    new URL(
        '../../resources/js/pages/dashboard/personal-work.css',
        import.meta.url,
    ),
    'utf8',
);
await test('My Work attaches true work tabs and selected content inside a single panel', () => {
    assert.match(source, /className="ew-tab-frame pw-frame">\s*<TabList/);
    assert.match(
        source,
        /className="ew-tab-panel pw-active-panel"[\s\S]*?role="tabpanel"[\s\S]*?<PersonalAgenda/,
    );
    assert.match(source, /<Segmented\s+label=\{t\('Display'\)\}/);
    assert.match(source, /<Segmented\s+label=\{t\('Task filters'\)\}/);
});
await test('personal agenda uses its independent authorized projection and retains calendar and status workflows', () => {
    assert.match(source, /const openItems = page.items.filter/);
    assert.match(source, /<PersonalAgenda\s+items=\{page\.agenda \?\? \[\]\}/);
    assert.match(source, /row.due_on >= today/);
    assert.match(source, /monthCounts=\{page\.month_counts/);
    assert.match(source, /agenda_month: month/);
    assert.match(source, /<PersonalCalendarSharing\s+calendar=\{calendar\}/);
    assert.match(source, /onChange=\{\(v\) => void status\(row, v\)\}/);
    assert.match(source, /<PersonalForm/);
    assert.match(styles, /\.pw-desk-list\s*\{[\s\S]*?grid-template-columns/);
});
