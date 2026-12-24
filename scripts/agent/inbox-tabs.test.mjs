import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const source = readFileSync(
    new URL(
        '../../Modules/Communications/resources/js/Pages/communications/index.tsx',
        import.meta.url,
    ),
    'utf8',
);
await test('Inbox true tabs attach all real views to the same panel', () => {
    assert.match(
        source,
        /className="comm-root comm-review ew-tab-frame">\s*<TabList/,
    );
    assert.match(source, /id="inbox-views"[^]*?attached/);
    assert.equal(source.match(/panelId: 'inbox-views-panel'/g)?.length, 3);
    assert.match(
        source,
        /id="inbox-views-panel"[^]*?role="tabpanel"[^]*?aria-labelledby=\{'inbox-views-tab-' \+ tab\}/,
    );
    assert.match(
        source,
        /className="ew-tab-panel comm-view-panel"[^]*?communications-threads[^]*?communications-mail-queue[^]*?comm-shell comm-inbox/,
    );
});
await test('Inbox preserves routes, query state, workspace-only reply and draft behavior', () => {
    assert.match(
        source,
        /const switchTab[^]*?router\.get\(base,[^]*?preserveState: true/,
    );
    assert.match(source, /setDrafts\(\{[^]*?\[key\]: e\.target\.value/);
    assert.match(source, /\/conversations\/\$\{lead\.id\}\/messages/);
    assert.match(source, /External messages are disabled\./);
    assert.match(source, /aria-pressed=\{unreadOnly\}/);
    assert.match(source, /aria-checked=\{preview\}/);
});

await test('Inbox retains sent timestamps within compact direction-aware speech bubbles', () => {
    assert.match(
        source,
        /className="comm-bubble"[^]*?\{m\.body\}[^]*?className="comm-message-time"[^]*?dateTime=\{\s*m\.sent_at\s*\}/,
    );
    const css = readFileSync(
        new URL(
            '../../Modules/Communications/resources/css/comms.css',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        css,
        /\.comm-review \.comm-choice\s*\{[^}]*min-height: 4\.25rem/,
    );
    assert.match(
        css,
        /\.comm-review \.comm-bubble::before\s*\{[^}]*inset-inline-start/,
    );
    assert.match(
        css,
        /\.comm-review \.comm-outgoing \.comm-bubble::before\s*\{[^}]*inset-inline-end/,
    );
});
