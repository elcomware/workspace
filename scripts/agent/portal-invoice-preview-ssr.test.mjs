import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';
import { compileFunction } from 'node:vm';
import React from 'react';
import { renderToString } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const root = new URL('../../', import.meta.url);
const path = 'Modules/Portal/resources/js/Components/';
const locale = JSON.parse(readFileSync(new URL('lang/fr.json', root), 'utf8'));
const t = (key, replacements = {}) =>
    (locale[key] ?? key).replace(/:([a-z_]+)/g, (_, name) =>
        String(replacements[name] ?? ':' + name),
    );
const formatter = {
    locale: 'fr-TG',
    date: (value) => value,
    dateTime: (value) => value,
    number: (value) => String(value),
    money: (value, currency) => {
        assert.equal(
            typeof value,
            'number',
            'Do not format an unavailable amount',
        );
        return currency + ':' + value;
    },
    percent: (value) => String(value * 100) + '%',
};
const h = React.createElement;
const clientShell = { date: (_formatter, value) => value };
const icon = () => h('span');
const baseMocks = {
    '@/lib/format': { useFormat: () => formatter },
    '@/lib/i18n': { useT: () => ({ t }) },
    '../ClientShell': clientShell,
    './ClientShell': clientShell,
    '@inertiajs/react': {
        Link: ({ children, href }) => h('a', { href }, children),
    },
    '@/components/design-system/Button': {
        Button: ({ children, ...props }) => h('button', props, children),
    },
    '@/components/design-system/Controls': {
        Combobox: ({ label }) => h('span', null, label),
    },
    '@/components/design-system/PreviewFrame': {
        PreviewFrame: () => {
            throw new Error('PreviewFrame rendered before browser hydration');
        },
    },
    'lucide-react': { ArrowRight: icon, Download: icon, Eye: icon },
};

function load(file, mocks) {
    const source = readFileSync(new URL(path + file, root), 'utf8');
    const output = ts.transpileModule(source, {
        compilerOptions: {
            target: ts.ScriptTarget.ES2022,
            module: ts.ModuleKind.CommonJS,
            jsx: ts.JsxEmit.ReactJSX,
            esModuleInterop: true,
        },
        fileName: file,
    }).outputText;
    const module = { exports: {} };
    compileFunction(output, ['require', 'module', 'exports'])(
        (id) => (Object.hasOwn(mocks, id) ? mocks[id] : require(id)),
        module,
        module.exports,
    );
    return module.exports;
}

const billing = load('billingDocument.ts', baseMocks);
const { InvoicePreview } = load('project/InvoicePreview.tsx', {
    ...baseMocks,
    '../billingDocument': billing,
});
const { InvoicesView } = load('project/InvoicesView.tsx', {
    ...baseMocks,
    '../billingDocument': billing,
    './InvoicePreview': { InvoicePreview },
    '@/components/design-system/DataTable': {
        DataTable: ({ rows, columns }) =>
            h(
                'div',
                null,
                rows.flatMap((row) =>
                    columns.map((column) =>
                        h(
                            'div',
                            { key: row.id + column.key },
                            column.render
                                ? column.render(row)
                                : column.value(row),
                        ),
                    ),
                ),
            ),
    },
});
const project = {
    id: '1',
    code: 'QA',
    name: 'Synthetic project',
    client: 'Synthetic client',
    owner: 'Synthetic owner',
    stage: 'Develop',
    due: null,
    tasksDone: 0,
    tasksTotal: 0,
};
const authorized = {
    amountState: 'legacy',
    id: '1',
    reference: 'QA-INV-1',
    issued: '2026-01-01',
    due: '2026-02-01',
    status: 'Part paid',
    currency: 'XOF',
    amount: 110,
    balance: 80,
    lines: [
        {
            description: 'Synthetic line title',
            quantity: '2',
            price: '50',
            taxRate: '10',
        },
    ],
    receipts: [
        {
            reference: 'QA-R-1',
            paid: '2026-01-10',
            method: 'Synthetic payment method',
            amount: 30,
        },
    ],
};
const unavailable = {
    ...authorized,
    id: '2',
    reference: 'QA-INV-2',
    amountState: 'unavailable',
    status: 'Unavailable',
    amount: null,
    balance: null,
    lines: [],
    receipts: [],
};
const base = '/portal/portal-qa/projects/1';

await test('direct selected authorized invoice can render on the server before canvas hydration', () => {
    assert.equal(typeof globalThis.document, 'undefined');
    const html = renderToString(
        h(InvoicePreview, {
            invoice: authorized,
            issuer: 'Synthetic issuer',
            project,
            base,
        }),
    );
    assert.match(html, /QA-INV-1/);
    assert.match(html, /Synthetic line title/);
    assert.match(html, /XOF:110/);
    assert.match(html, /XOF:80/);
    assert.doesNotMatch(html, /Télécharger le PDF|<canvas|class="sr-only"/);
});

await test('unavailable or unqualified invoice exposes only neutral identity, no computed amount or PDF', () => {
    for (const invoice of [
        unavailable,
        // An unexpected stale/unknown discriminant must not revive amount rendering.
        { ...authorized, amountState: undefined, reference: 'QA-INV-3' },
    ]) {
        const html = renderToString(
            h(InvoicePreview, {
                invoice,
                issuer: 'Synthetic issuer',
                project,
                base,
            }),
        );
        assert.match(html, /indisponible/i);
        assert.match(html, new RegExp(invoice.reference));
        assert.doesNotMatch(
            html,
            /Synthetic line title|QA-R-1|XOF:110|XOF:80|Télécharger le PDF|<canvas/,
        );
    }
});

await test('mixed availability never presents a partial currency aggregate as the outstanding balance', () => {
    const html = renderToString(
        h(InvoicesView, {
            invoices: [authorized, unavailable],
            organization: { name: 'Synthetic issuer', slug: 'portal-qa' },
            project,
            url: base,
            current: null,
        }),
    );
    assert.match(html, /Solde indisponible · XOF/);
    assert.match(html, /Montant indisponible/);
    assert.match(html, /QA-INV-2/);
    assert.doesNotMatch(html, /XOF:80<!-- --> <!-- -->Solde à payer/);
});

await test('outstanding balance sums exact integer cents and withholds unsafe or incomplete totals', () => {
    const row = (value) => ({ ...authorized, amount: value, balance: value });
    assert.equal(billing.outstandingBalance([row(0.1), row(0.2)]), 0.3);
    assert.equal(billing.outstandingBalance([row(0.1 + 0.2)]), null);
    assert.equal(billing.outstandingBalance([row(100_000_000_000)]), null);
    assert.equal(billing.outstandingBalance([row(0.1), unavailable]), null);
    assert.equal(
        billing.outstandingBalance(
            Array.from({ length: 451 }, () => row(99_999_999_999.99)),
        ),
        null,
    );
    assert.equal(
        billing.hasAvailableAmounts({ ...row(0.1), balance: 0.2 }),
        false,
    );
});

await test('canvas uses localized fixed labels without changing authored words or legacy amounts', () => {
    const words = [];
    const oldDocument = globalThis.document;
    globalThis.document = {
        createElement: (tag) => {
            assert.equal(tag, 'canvas');
            return {
                getContext: () => ({
                    scale() {},
                    fillRect() {},
                    fillText: (value) => words.push(value),
                    measureText: (value) => ({ width: value.length * 5 }),
                }),
            };
        },
    };
    try {
        const sheets = billing.billingPages(
            formatter,
            'Synthetic issuer',
            project,
            authorized,
            t,
        );
        assert.equal(sheets.length, 1);
        assert.ok(words.includes('Facture'));
        assert.ok(words.includes('Total TTC'));
        assert.ok(words.includes('Solde à payer'));
        assert.ok(words.includes('XOF:110'));
        assert.ok(words.includes('XOF:80'));
        assert.ok(words.some((word) => word.trim() === 'Synthetic line title'));
        words.length = 0;
        billing.billingPages(
            formatter,
            'Synthetic issuer',
            project,
            authorized,
            t,
            authorized.receipts[0],
        );
        assert.ok(words.includes('Reçu de paiement'));
        assert.ok(words.includes('Synthetic payment method'));
        assert.ok(words.includes('XOF:30'));
    } finally {
        if (oldDocument === undefined) delete globalThis.document;
        else globalThis.document = oldDocument;
    }
});
