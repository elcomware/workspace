import type { Posting } from '../../lib/finance-summary';
import type { BillingReadTotal } from './billing-read-totals';

export type Receipt = {
    id: string;
    amount: number;
    date: string;
    reference: string;
    author: string;
    readAmount?:
        | { state: 'exact'; amount: string; currency: string }
        | { state: 'unavailable' };
};
export type BillingReadAmounts =
    | {
          source: 'issued_frozen' | 'legacy_calculated';
          currency: string;
          net: string;
          tax: string;
          gross: string;
          received: string;
          balance: string;
      }
    | { source: 'unavailable'; currency: string };

export type Invoice = {
    id: string;
    reference: string;
    title: string;
    projectId: string;
    accountId: number;
    client: string;
    amount: number;
    received: number;
    billingAmounts?: BillingReadAmounts;
    due: string;
    issuedOn: string | null;
    status: string;
    payments: Receipt[];
};
export type Project = {
    id: string;
    name: string;
    client: string;
    accountId: number;
    accepted: number | null;
};
export type Billing = {
    projects: Project[];
    invoices: Invoice[];
    postings: Posting[];
    accounts: Record<string, string>;
    journalTypes: [string, string, string, string][];
    payrollAwaiting: number;
    canPayroll: boolean;
    canProjects: boolean;
    today: string;
};
export type Ctx = {
    organization: { id: number; name: string; slug: string; currency: string };
    canManage: boolean;
    billing: Billing;
    base: string;
    work: string;
    entityId: number;
};
export type PaymentRow = {
    id: string;
    invoice: Invoice;
    amount: number;
    date: string;
    reference: string;
    author: string;
    readAmount?: Receipt['readAmount'];
};
export type ProjectAccount = Project & {
    agreed: boolean;
    contract: number;
    remaining: number;
    open: number;
    billed: number;
    paid: number;
    readTotals?: {
        billed: BillingReadTotal;
        open: BillingReadTotal;
        paid: BillingReadTotal;
    };
};

/** Entity, rules and period shared by every section. */
export type FinanceShared = {
    organization: { id: number; name: string; slug: string; currency: string };
    entity: {
        id: number;
        name: string;
        country: string;
        currency: string;
        legalForm: string | null;
        packCode: string;
        fiscalYearStartMonth: number;
        isPrimary: boolean;
    };
    entities: {
        id: number;
        name: string;
        country: string;
        isPrimary: boolean;
    }[];
    rules: { name: string; verified: boolean };
    section: string;
    canManage: boolean;
    today: string;
    period: { id: number; starts: string; ends: string; status: string } | null;
    meId: number;
};

export type Journal = 'VT' | 'AC' | 'BQ' | 'CA' | 'OD';
export const JOURNALS: { value: Journal; label: string }[] = [
    { value: 'VT', label: 'Sales (VT)' },
    { value: 'AC', label: 'Purchases (AC)' },
    { value: 'BQ', label: 'Bank (BQ)' },
    { value: 'CA', label: 'Cash (CA)' },
    { value: 'OD', label: 'Miscellaneous (OD)' },
];
export const journalName = (code: string) =>
    JOURNALS.find((j) => j.value === code)?.label ?? code;

export type EntryState = 'draft' | 'posted' | 'reversed' | 'discarded';
export const STATE_LABEL: Record<string, string> = {
    draft: 'Draft',
    posted: 'Posted',
    reversed: 'Reversed',
    discarded: 'Discarded',
};

export type EntryRow = {
    id: number;
    reference: string;
    date: string;
    description: string;
    journal: string;
    amount: string;
    currency: string;
    state: EntryState;
    postedBy: number | null;
    reversalOf: number | null;
};
export type EntryLine = {
    id: number;
    accountId: number;
    account: string;
    memo: string | null;
    debit: string;
    credit: string;
    projectId: number | null;
};
export type EntryDetail = {
    id: number;
    reference: string;
    isDraft: boolean;
    state: EntryState;
    date: string;
    description: string;
    journal: string;
    kind: string;
    currency: string;
    postedBy: number | null;
    periodId: number;
    periodOpen: boolean;
    lines: EntryLine[];
    debits: string;
    credits: string;
    sources: {
        kind: string;
        label: string;
        reference: string;
        section: string;
    }[];
    reversedBy: { id: number; reference: string } | null;
    reversalOf: { id: number; reference: string } | null;
    canReverse: boolean;
    activity: { at: string; by: number | null; text: string }[];
};
export type AccountChoice = {
    value: number;
    label: string;
    postable: boolean;
    active: boolean;
};
export type TableState = {
    total: number;
    page: number;
    perPage: number;
    sort: { key: string; dir: 'asc' | 'desc' } | null;
    search: string;
    filters: Record<string, string[]>;
    facets: Record<string, { value: string; count: number }[]>;
};
export type ChartAccount = {
    id: number;
    parentId: number | null;
    code: string;
    name: string;
    officialName: string;
    class: number;
    side: 'debit' | 'credit';
    postable: boolean;
    active: boolean;
    inChart: boolean;
    role: string | null;
    balance: string;
    blocker: string | null;
};
export type TrialRow = {
    id: number;
    code: string;
    name: string;
    class: number;
    open_debit: string;
    open_credit: string;
    move_debit: string;
    move_credit: string;
    close_debit: string;
    close_credit: string;
};
export type TrialData = {
    rows: TrialRow[];
    classes: ({ class: number } & Record<string, string | number>)[];
    totals: Record<string, string>;
    balanced: boolean;
};
export type LedgerRow = {
    id: number;
    entry_id: number;
    date: string;
    journal: string;
    reference: string;
    description: string;
    debit: string;
    credit: string;
    balance: string;
};
