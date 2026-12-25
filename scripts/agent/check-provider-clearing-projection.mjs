// Synthetic management activity projection only: not a real provider capture or payout.
import assert from 'node:assert/strict';
import { financeSummary } from '../../Modules/Finance/resources/js/lib/finance-summary.ts';

const row = (id, debit, credit, amount, invoiceId, flow = '') => ({
    id,
    date: '2026-06-10',
    kind: 'Synthetic journal',
    reference: id,
    memo: 'Synthetic only',
    project: '',
    by: 'Finance',
    debit,
    credit,
    amount,
    flow,
    estimated: false,
    invoiceId,
    entryId: null,
    reverses: null,
    reversed: false,
});
const invoice = row('invoice', 'receivable', 'sales', 100, 'invoice-1');
const capture = row(
    'capture',
    'provider_clearing',
    'receivable',
    100,
    'invoice-1',
);
const payout = row(
    'payout',
    'cash',
    'provider_clearing',
    100,
    '',
    'Operations',
);
const captured = financeSummary(
    [invoice, capture],
    [],
    '2026-06-01',
    '2026-06-10',
);
assert.equal(captured.cash, 0);
assert.equal(captured.receivable, 0);
assert.equal(captured.providerClearing, 100);
assert.equal(captured.currentAssets, 100);
assert.equal(captured.flow.Operations, 0);
const banked = financeSummary(
    [invoice, capture, payout],
    [],
    '2026-06-01',
    '2026-06-10',
);
assert.equal(banked.cash, 100);
assert.equal(banked.providerClearing, 0);
assert.equal(banked.currentAssets, 100);
assert.equal(banked.flow.Operations, 100);
console.log(
    'Captured 100 clearing / 0 cash; payout 0 clearing / 100 cash; current assets stable.',
);
