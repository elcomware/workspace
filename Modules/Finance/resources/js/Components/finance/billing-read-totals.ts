import type { Formatter } from '@/lib/format';
import type { Invoice } from './types';

export type BillingReadTotal =
    | { state: 'legacy'; value: number }
    | { state: 'exact'; amount: string; currency: string }
    | { state: 'unavailable' | 'mixed_currency' };

export type BillingReadField = 'gross' | 'received' | 'balance';

export function hasReviewedBilling(invoices: Invoice[]): boolean {
    return invoices.some(
        ({ billingAmounts }) =>
            billingAmounts?.source === 'issued_frozen' ||
            billingAmounts?.source === 'unavailable',
    );
}

function units(amount: string): bigint | null {
    const match = /^(-?)(\d+)(?:\.(\d{1,4}))?$/.exec(amount);
    if (!match) return null;
    const [, minus, whole, fraction = ''] = match;
    const value = BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0'));
    return minus ? -value : value;
}

function fromUnits(amount: bigint): string {
    const positive = amount < 0n ? -amount : amount;
    return (
        (amount < 0n ? '-' : '') +
        (positive / 10000n).toString() +
        '.' +
        (positive % 10000n).toString().padStart(4, '0')
    );
}

/** Preserve the old presentation only for a genuinely legacy-only selection. */
export function billingReadTotal(
    invoices: Invoice[],
    field: BillingReadField,
    currency: string,
    legacy: () => number,
    includeExact = hasReviewedBilling(invoices),
): BillingReadTotal {
    if (!includeExact) return { state: 'legacy', value: legacy() };

    let total = 0n;
    for (const invoice of invoices) {
        const row = invoice.billingAmounts;
        if (!row || row.source === 'unavailable')
            return { state: 'unavailable' };
        if (row.currency !== currency) return { state: 'mixed_currency' };
        const amount = units(row[field]);
        if (amount === null) return { state: 'unavailable' };
        total += amount;
    }

    return { state: 'exact', amount: fromUnits(total), currency };
}

export function billingReadLabel(
    formatter: Formatter,
    value: BillingReadTotal,
    t: (key: string) => string,
): string {
    switch (value.state) {
        case 'legacy':
            return formatter.money(value.value);
        case 'exact':
            return formatter.decimal(value.amount) + ' ' + value.currency;
        case 'mixed_currency':
            return t('Currencies differ');
        case 'unavailable':
            return t('Amount unavailable');
    }
}

export function billingReadCell(value: BillingReadTotal): string | number {
    return value.state === 'exact'
        ? value.amount
        : value.state === 'legacy'
          ? value.value
          : '';
}

export function billingReadShare(
    part: BillingReadTotal,
    total: BillingReadTotal,
): number {
    if (part.state === 'legacy' && total.state === 'legacy') {
        return total.value ? (part.value * 100) / total.value : 0;
    }
    if (part.state !== 'exact' || total.state !== 'exact') return 0;
    const numerator = units(part.amount);
    const denominator = units(total.amount);
    if (numerator === null || denominator === null || denominator <= 0n)
        return 0;
    return Number((numerator * 10000n) / denominator) / 100;
}
