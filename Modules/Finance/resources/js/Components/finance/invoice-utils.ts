import type { Formatter } from '@/lib/format';
import type {
    Invoice,
    Project,
    Billing,
    Ctx,
    PaymentRow,
    ProjectAccount,
} from './types';
import { router } from '@inertiajs/react';

/** A draft invoice has no number yet: show the word, never the placeholder. */
export const invoiceNumber = (reference: string) =>
    reference.startsWith('DRAFT-') ? 'Draft' : reference;

export const received = (i: Invoice) =>
    i.status === 'Paid' ? i.amount : i.received;
export const balance = (i: Invoice) => Math.max(0, i.amount - received(i));
export const daysOverdue = (i: Invoice, today: string) =>
    i.status === 'Issued'
        ? Math.max(
              0,
              Math.floor((Date.parse(today) - Date.parse(i.due)) / 86400000),
          )
        : 0;
export const ageing = (i: Invoice, today: string) =>
    i.status !== 'Issued'
        ? i.status
        : daysOverdue(i, today) > 60
          ? '61+ days'
          : daysOverdue(i, today) > 30
            ? '31–60 days'
            : daysOverdue(i, today) > 0
              ? '1–30 days'
              : 'Current';

/** Hands a draft to the document studio (prototype: prepareDocument). */
export function prepareDocument(
    work: string,
    input: {
        kind: string;
        title: string;
        body: string;
        recipient?: string;
        reference?: string;
    },
) {
    sessionStorage.setItem('ew-document-handoff', JSON.stringify(input));
    router.visit(work + '/documents?handoff=1');
}

export type BillingState = {
    ctx: Ctx;
    formatter: Formatter;
    today: string;
    base: string;
    work: string;
    billing: Billing;
    invoices: Invoice[];
    projects: Project[];
    scoped: Invoice[];
    rows: Invoice[];
    payments: PaymentRow[];
    accounts: ProjectAccount[];
    scope: string;
    setScope: (id: string) => void;
    project: string;
    setProject: (id: string) => void;
    bucket: string;
    setBucket: (key: string) => void;
    setPage: (page: string) => void;
    edit: Invoice | 'new' | undefined;
    setEdit: (value: Invoice | 'new' | undefined) => void;
    current: Invoice | undefined;
    selected: Project | undefined;
    unbilled: number;
    issuing: Invoice[];
    setIssuing: (list: Invoice[]) => void;
    issueNote: string;
    setIssueNote: (note: string) => void;
    payment: Invoice | undefined;
    setPayment: (invoice: Invoice | undefined) => void;
    printed: Invoice | undefined;
    setPrinted: (invoice: Invoice | undefined) => void;
    outstanding: (items: Invoice[]) => number;
    client: (invoice: Invoice) => Project | undefined;
    goProject: (id: string) => void;
    open: (invoice?: Invoice, projectId?: string) => void;
    remind: (invoice: Invoice) => void;
    save: (data: FormData) => Promise<boolean>;
    issue: () => Promise<boolean>;
    collect: (data: FormData) => Promise<boolean>;
};
