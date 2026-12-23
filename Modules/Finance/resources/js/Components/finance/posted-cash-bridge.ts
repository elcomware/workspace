type Amounts = {
    inflow: string;
    outflow: string;
    net: string;
    entries: number;
};
type Scope = { entityId: number; from: string; through: string };
export type Bridge = Scope & {
    state: 'available';
    currency: string;
    accounts: number;
    opening: string;
    closing: string;
    difference: string;
    period: Amounts;
    internal: Amounts;
    unclassified: Amounts;
};
export const reasons = {
    requires_postgresql: 'Exact cash balances are unavailable on this server.',
    invalid_bank_mapping:
        'A bank account points to an invalid cash ledger account.',
    ambiguous_bank_mapping:
        'Multiple bank accounts point to the same cash ledger account.',
    bank_currency_mismatch: 'A linked bank account uses a different currency.',
    mixed_ledger_currency:
        'Cash postings use different currencies, including earlier entries.',
    no_identified_accounts: 'No cash accounts are identified for this entity.',
    malformed_posted_entry:
        'A posted cash journal has an invalid account or unbalanced entry.',
    does_not_reconcile: 'Opening, movements and closing do not agree.',
} as const;
type Reason = keyof typeof reasons;
type Blocked = Scope & { state: 'unavailable'; reason: Reason };
export type Result = { key: string } & (
    | { state: 'ready'; report: Bridge }
    | { state: 'blocked'; report: Blocked }
    | { state: 'range' | 'access' | 'unavailable' | 'calendar' | 'rate' }
);

export function dateInput(value: string): string {
    if (!/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) || value < '0002-01-01')
        return '';
    const date = new Date(value + 'T12:00:00Z');
    return Number.isFinite(date.getTime()) &&
        date.toISOString().slice(0, 10) === value
        ? value
        : '';
}

const decimal = (value: unknown): value is string =>
    typeof value === 'string' && /^-?\d+\.\d{4}$/.test(value);
const count = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;
const object = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
function amounts(value: unknown): value is Amounts {
    return (
        object(value) &&
        decimal(value.inflow) &&
        decimal(value.outflow) &&
        decimal(value.net) &&
        count(value.entries)
    );
}

export function checkedResult(
    body: unknown,
    entity: number,
    requestedFrom: string,
    requestedTo: string,
    today: string,
    key: string,
): Result {
    if (
        !object(body) ||
        body.entityId !== entity ||
        typeof body.from !== 'string' ||
        typeof body.through !== 'string' ||
        !dateInput(body.from) ||
        !dateInput(body.through) ||
        body.from > body.through ||
        body.through > today ||
        (requestedFrom && body.from !== requestedFrom) ||
        body.through !== (requestedTo || today)
    )
        return { key, state: 'unavailable' };
    const scope = { entityId: entity, from: body.from, through: body.through };
    if (
        body.state === 'unavailable' &&
        typeof body.reason === 'string' &&
        Object.prototype.hasOwnProperty.call(reasons, body.reason)
    )
        return {
            key,
            state: 'blocked',
            report: {
                ...scope,
                state: 'unavailable',
                reason: body.reason as Reason,
            },
        };
    if (
        body.state === 'available' &&
        typeof body.currency === 'string' &&
        /^[A-Z]{3}$/.test(body.currency) &&
        count(body.accounts) &&
        body.accounts > 0 &&
        decimal(body.opening) &&
        decimal(body.closing) &&
        body.difference === '0.0000' &&
        amounts(body.period) &&
        amounts(body.internal) &&
        amounts(body.unclassified) &&
        body.internal.net === '0.0000'
    )
        return {
            key,
            state: 'ready',
            report: {
                ...scope,
                state: 'available',
                currency: body.currency,
                accounts: body.accounts,
                opening: body.opening,
                closing: body.closing,
                difference: body.difference,
                period: body.period,
                internal: body.internal,
                unclassified: body.unclassified,
            },
        };
    return { key, state: 'unavailable' };
}
