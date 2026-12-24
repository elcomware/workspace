// Layout contract for the Legal entities register and its single selected inspector.
// Runtime geometry and inline editing are checked separately in the browser.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const root = '../../Modules/Access/resources/';
const page = readFileSync(
    new URL(root + 'js/Pages/access/entities.tsx', import.meta.url),
    'utf8',
);
const columns = readFileSync(
    new URL(root + 'js/Components/access/EntityColumns.tsx', import.meta.url),
    'utf8',
);
const inspector = readFileSync(
    new URL(
        root + 'js/Components/access/EntityDetailPanel.tsx',
        import.meta.url,
    ),
    'utf8',
);
const css = readFileSync(
    new URL(root + 'css/legal-entities.css', import.meta.url),
    'utf8',
);

await test('the register reserves nearly half of the split for the selected inspector', () => {
    assert.match(page, /defaultSize=\{52\}/);
    assert.match(page, /max=\{54\}/);
    assert.match(
        css,
        /\.le-root \.le-register-split\s*\{[^}]*align-items:\s*start/s,
    );
});

await test('the register opens with name, country, currency and rule status; retains optional columns', () => {
    const entries = Array.from(
        columns.matchAll(/key:\s*'([^']+)'([\s\S]*?)(?=key:\s*'|\n    \];)/g),
        (match) => ({
            key: match[1],
            hidden: /hidden:\s*true/.test(match[2]),
        }),
    );
    assert.deepEqual(
        entries.filter(({ hidden }) => !hidden).map(({ key }) => key),
        ['name', 'country', 'currency', 'rules'],
    );
    assert.deepEqual(
        entries.filter(({ hidden }) => hidden).map(({ key }) => key),
        ['legal_form', 'tax_id'],
    );
    assert.match(columns, /aria-current=\{r.id === selectedId/);
});

await test('identity, registration and country rules remain distinct and keep calendar scope', () => {
    const identity = inspector.indexOf("t('Entity identity')");
    const registration = inspector.indexOf("t('Registration')");
    const rules = inspector.indexOf("t('Country rules')");
    assert.ok(identity >= 0 && identity < registration && registration < rules);
    assert.match(
        inspector.slice(identity, registration),
        /value=\{selected.currency\}/,
    );
    assert.match(
        inspector.slice(registration, rules),
        /value=\{selected.address \?\? ''\}/,
    );
    assert.match(inspector.slice(rules), /ruleLabel\(t, rulesVerified\)/);
    assert.match(inspector.slice(rules), /\{calendarsHref && \(/);
    assert.match(
        page,
        /canManageCalendars\s*\?\s*`\$\{base\}\/calendars#accounting`/,
    );
});

await test('selected entity starts read-only, with explicit per-group editing reset on selection', () => {
    assert.match(page, /<EntityDetailPanel\s+key=\{selected.id\}/);
    assert.match(inspector, /useState<EditGroup>\(null\)/);
    assert.match(inspector, /aria-expanded=\{editing === group\}/);
    assert.match(inspector, /t\('Not set'\)/);
    assert.ok(
        (inspector.match(/editing === 'identity' \?/g) ?? []).length >= 4,
    );
    assert.ok(
        (inspector.match(/editing === 'registration' \?/g) ?? []).length >= 3,
    );
});
