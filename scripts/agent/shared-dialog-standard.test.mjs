import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { test } from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

await test('native frame owns top-layer modality but delegates dismissal', () => {
    const frame = read(
        'resources/js/components/design-system/NativeModalFrame.tsx',
    );
    assert.match(frame, /dialog\.showModal\(\)/);
    assert.match(frame, /if \(dialog\.open\) dialog\.close\(\)/);
    assert.match(frame, /event\.preventDefault\(\);\s*onRequestClose\(\)/);
    assert.match(frame, /trigger\.isConnected/);
    assert.match(frame, /data-dialog-initial-focus/);
    assert.match(frame, /trigger\.focus\(\{ preventScroll: true \}\)/);
    assert.match(frame, /backdropDown\.current\s*&&/);
    assert.match(frame, /event\.target === event\.currentTarget/);
});

await test('the same obsidian scrim covers native and Radix modal surfaces in both themes', () => {
    const css = read('resources/css/design-system/dialog-standard.css');
    assert.match(css, /dialog:modal:not\(\.ew-menu\)::backdrop/);
    assert.match(css, /var\(--elcomware-obsidian-ink, #12161f\) 65%/);
    assert.match(css, /\[data-slot='dialog-overlay'\]/);
    assert.match(css, /\[data-slot='sheet-overlay'\]/);
    assert.match(css, /prefers-reduced-motion: reduce/);
    assert.match(css, /--dialog-surface: color-mix\(/);
    assert.match(css, /--dialog-chrome: var\(--chip\)/);
    assert.match(css, /background-color: var\(--dialog-control\)/);
    assert.match(css, /button:is\(\.vc-field, \.vc-member\)/);
    assert.match(css, /outline: 2px solid var\(--quiet\)/);
    assert.match(css, /outline-offset: -2px/);
    assert.match(css, /outline: 2px solid var\(--brand-action-ink\)/);
    assert.match(css, /forced-colors: active/);
    assert.match(css, /\.ew-native-dialog:not\(\[open\]\)/);
    assert.match(
        read('resources/css/app.css'),
        /@import '\.\/design-system\/dialog-standard\.css'/,
    );
});

await test('legacy role-only feature dialogs use native frame, with existing busy guards', () => {
    for (const name of [
        'PlanModal',
        'OkrModal',
        'KpisSection',
        'StrategyMapSection',
        'InitiativesSection',
        'ReviewsSection',
    ]) {
        const source = read(
            'Modules/Strategy/resources/js/Components/strategy/' +
                name +
                '.tsx',
        );
        assert.match(source, /<NativeModalFrame/);
        assert.doesNotMatch(source, /className="dir-modal-wrap"/);
        assert.match(source, /onRequestClose=/);
    }
    const archive = read(
        'Modules/Access/resources/js/Components/access/ArchiveEntityDialog.tsx',
    );
    assert.match(archive, /<NativeModalFrame/);
    assert.match(archive, /if \(!archiving\) onClose\(\)/);
    assert.match(archive, /data-dialog-initial-focus[\s\S]{0,160}Keep entity/);
    const plan = read(
        'Modules/Strategy/resources/js/Components/strategy/PlanModal.tsx',
    );
    assert.match(plan, /if \(!busy\) onClose\(\)/);
    assert.match(plan, /data-dialog-initial-focus/);
    assert.match(
        read('Modules/Strategy/resources/js/Components/strategy/OkrModal.tsx'),
        /data-dialog-initial-focus/,
    );
});
