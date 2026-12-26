import { type Formatter } from '@/lib/format';
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';

// Server props, shaped like the v11 office model (see SalesDashboardData.php).
export type Stage = 'New' | 'Discovery' | 'Proposal' | 'Won' | 'Lost';
export type Activity = { id: string; author: string; at: string; body: string };
export type Lead = {
    id: string;
    kind: 'enquiry' | 'opportunity';
    recordId: number;
    enquiryId: number | null;
    accountId: number | null;
    contactId: number | null;
    name: string;
    organisation: string;
    preferred: 'email' | 'phone' | 'whatsapp';
    contact: string;
    objective: string;
    source: string;
    service: string;
    goal: string;
    budget: string;
    timeframe: string;
    owner: number | null;
    created: string;
    followUp: string;
    nextAction: string;
    stage: Stage;
    activities: Activity[];
    requestedOffers: { id: string; label: string; price: number }[];
    fixedRequestOrder?: {
        state: 'ready' | 'stale' | 'closed' | 'linked';
        order_id: number | null;
        reference: string | null;
    };
    fixedRequest?: {
        offer_code: string;
        title_en: string;
        title_fr: string;
        scope_en: string;
        scope_fr: string;
        terms_en: string;
        terms_fr: string;
        terms_version: string;
        currency: string;
        minor_units: number;
        net: string;
        tax: string;
        total: string;
    };
    title: string;
    forecast: string;
    currency: string;
    projectId?: string | null;
    contractReference: string | null;
    contractStarts: string | null;
    answers: { question: string; response: unknown }[];
};
export type QuoteItem = {
    offerId: number | null;
    label: string;
    qty: number;
    price: number;
    taxRate: number;
};
export type QuoteStatus =
    | 'Draft'
    | 'Shared'
    | 'Accepted'
    | 'Declined'
    | 'Superseded';
export type Quote = {
    entryStages: string[];
    id: string;
    recordId: number;
    leadId: string;
    title: string;
    reference: string;
    revision: number;
    created: string;
    validUntil: string;
    status: QuoteStatus;
    rawStatus: string;
    notes: string;
    currency: string;
    items: QuoteItem[];
    subtotal: number;
    tax: number;
    total: number;
    projectId?: string | null;
    contractReference: string | null;
};
export type Member = { id: number; name: string };
export type OfferOption = {
    id: number;
    code: string;
    name: string;
    price_amount: string;
    price_currency: string | null;
};
export type ContactRow = {
    id: number;
    account_id: number;
    account_name: string;
    name: string;
    email: string | null;
    phone: string | null;
    job_title: string | null;
    consent_at: string | null;
};
export type SalesProps = {
    organization: { id: number; name: string; slug: string; currency: string };
    leads: Lead[];
    quotes: Quote[];
    contacts: ContactRow[];
    accounts: {
        id: number;
        name: string;
        contacts_count: number;
        status?: string;
    }[];
    offers: OfferOption[];
    members: Member[];
    documentContact: {
        organisation: string;
        address: string;
        phone: string;
        email: string;
    };
    salesAccess: {
        pipeline: boolean;
        contacts: boolean;
        accounts: boolean;
        proposals: boolean;
        pipelineCreate: boolean;
        pipelineUpdate: boolean;
        pipelineUpdateLinked: boolean;
        pipelineMove: boolean;
        pipelineClose: boolean;
        pipelineImport: boolean;
        pipelineFollowUp: boolean;
        pipelineLog: boolean;
        pipelineExport: boolean;
        contactsExport: boolean;
        accountsCreate: boolean;
        contactsCreate: boolean;
        proposalsCreate: boolean;
        proposalsUpdate: boolean;
        proposalsShare: boolean;
        proposalsDecline: boolean;
        proposalsAccept: boolean;
        proposalsDraft: boolean;
        pipelineDraft: boolean;
        proposalsExport: boolean;
    };
    currentMemberId: number;
};

// Everything a screen needs, like the prototype's PanelProps.
export type Ctx = SalesProps & {
    base: string;
    view: 'crm' | 'contacts' | 'proposals';
    go: (view: string, id?: string) => void;
    post: (
        path: string,
        data: Record<string, unknown>,
        done?: (ok: boolean, error: string) => void,
    ) => void;
};

export const blankLead = (): Lead => ({
    id: '',
    kind: 'enquiry',
    recordId: 0,
    enquiryId: null,
    accountId: null,
    contactId: null,
    name: '',
    organisation: '',
    preferred: 'email',
    contact: '',
    objective: '',
    source: 'Direct',
    service: 'unsure',
    goal: 'unsure',
    budget: '',
    timeframe: 'flexible',
    owner: null,
    created: '',
    followUp: '',
    nextAction: '',
    stage: 'New',
    activities: [],
    requestedOffers: [],
    title: '',
    forecast: '0',
    currency: 'XOF',
    contractReference: null,
    contractStarts: null,
    answers: [],
});

export const lanes = ['New', 'Discovery', 'Proposal', 'Won'] as const;
export const serviceNames: Record<string, string> = {
    identity: 'Brand & identity',
    technology: 'Websites, software & spaces',
    environment: 'Installation & training',
    unsure: 'Combined brief',
};
export const channels: Record<string, string> = {
    email: 'Email',
    phone: 'Phone',
    whatsapp: 'WhatsApp',
};
export const timeframes: Record<string, string> = {
    soon: 'Within a month',
    quarter: '1–3 months',
    later: 'More than 3 months',
    flexible: 'Flexible',
};
export const goals: Record<string, string> = {
    launch: 'Launch',
    upgrade: 'Upgrade',
    unsure: 'Exploring',
};
export const lookup = (names: Record<string, string>, key: string) =>
    names[key] || key || 'To confirm';

export const today = () => new Date().toISOString().slice(0, 10);
export const offset = (days: number) =>
    new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
export const money = (
    formatter: Formatter,
    n: number,
    currency = formatter.currency,
) => formatter.money(n, currency);
export const stamp = (formatter: Formatter, s: string) =>
    !s
        ? 'No date'
        : s.slice(0, 4) !== today().slice(0, 4)
          ? formatter.date(s.slice(0, 10))
          : formatter.dateShort(s.slice(0, 10));
export const isOpen = (l: Lead) => !['Won', 'Lost'].includes(l.stage);
export const title = (l: Lead) => l.organisation || l.name;
export const person = (c: Ctx, id: number | null) =>
    c.members.find((m) => m.id === id)?.name || 'Unassigned';
export const refNo = (q: Quote) =>
    q.reference + (q.revision > 1 ? ' r' + q.revision : '');
export const contactKey = (contact: string) =>
    /^\+?[\d ().-]+$/.test(contact)
        ? contact.replace(/\D/g, '').replace(/^00/, '')
        : contact.trim().toLowerCase();
export const keyFor = (l: Lead) => contactKey(l.contact) || l.id;
export const byLead = (c: Ctx, l: Lead) =>
    c.quotes
        .filter((q) => q.leadId === l.id && q.status !== 'Superseded')
        .sort((a, b) => b.created.localeCompare(a.created));
export const versions = (c: Ctx, l: Lead) =>
    c.quotes
        .filter((q) => q.leadId === l.id)
        .sort((a, b) => b.created.localeCompare(a.created));
export const current = (c: Ctx, l: Lead) =>
    byLead(c, l).find((q) => q.status === 'Accepted') ||
    byLead(c, l).find((q) => q.status !== 'Declined');
export const matched = (terms: string, ...parts: string[]) =>
    parts.join(' ').toLowerCase().includes(terms.trim().toLowerCase());

/** Draft an email or branded document in the document studio. */
export function draftDocument(
    c: Ctx,
    kind: 'Email' | 'Proposal',
    docTitle: string,
    body: string,
) {
    c.post('/drafts', { kind, title: docTitle, body });
}
export function draftNote(c: Ctx, l: Lead) {
    draftDocument(
        c,
        'Email',
        'Following up with ' + title(l),
        [
            'Hello ' + l.name + ',',
            'I’d like to confirm the need we discussed.',
            l.objective,
            l.requestedOffers.length
                ? 'We could help with ' +
                  l.requestedOffers.map((o) => o.label).join(', ') +
                  '.'
                : '',
            'Would a short call this week work for you?',
        ]
            .filter(Boolean)
            .join('\n\n'),
    );
}
export function draftQuote(formatter: Formatter, c: Ctx, l: Lead, q: Quote) {
    draftDocument(
        c,
        'Proposal',
        q.title,
        [
            '## Your brief',
            l.objective,
            '## Deliverables',
            ...q.items.map(
                (i) =>
                    i.qty +
                    ' × ' +
                    i.label +
                    ' · ' +
                    money(formatter, i.qty * i.price, q.currency),
            ),
            'Total · ' + money(formatter, q.total, q.currency),
            q.notes,
            'Valid until ' + stamp(formatter, q.validUntil),
        ]
            .filter(Boolean)
            .join('\n\n'),
    );
}

export function firstError(errors: Record<string, string>) {
    return Object.values(errors)[0] || 'Could not save this change.';
}

export function visit(url: string) {
    router.visit(url, { preserveScroll: false });
}

export function Dialog({
    label,
    closeLabel = 'Close',
    close,
    children,
}: {
    label: string;
    closeLabel?: string;
    close: () => void;
    children: ReactNode;
}) {
    return (
        <NativeModalFrame
            className="sales-dialog"
            aria-label={label}
            onRequestClose={close}
        >
            <div className="sales-head">
                <h2>{label}</h2>
                <button
                    type="button"
                    aria-label={closeLabel}
                    className="sales-icon"
                    onClick={close}
                >
                    <X />
                </button>
            </div>
            {children}
        </NativeModalFrame>
    );
}

export function Badge({
    value,
    label = value,
}: {
    value: string;
    label?: string;
}) {
    return (
        <span className="sales-badge" data-kind={value}>
            {label}
        </span>
    );
}

export function Avatar({ name }: { name: string }) {
    return (
        <span className="sales-avatar" title={name} aria-label={name}>
            {name === 'Unassigned'
                ? '–'
                : name
                      .split(' ')
                      .map((w) => w[0])
                      .join('')
                      .slice(0, 2)
                      .toUpperCase()}
        </span>
    );
}

export function OwnerOptions({ members }: { members: Member[] }) {
    return (
        <>
            {members.map((m) => (
                <option key={m.id} value={m.id}>
                    {m.name}
                </option>
            ))}
        </>
    );
}

export function DocumentContact({ c }: { c: Ctx }) {
    const { organisation, address, phone, email } = c.documentContact;
    const line = [phone, email].filter(Boolean).join(' · ');
    if (!organisation && !address && !line) return null;
    return (
        <address className="ew-document-contact">
            {organisation && <strong>{organisation}</strong>}
            {address && <span>{address}</span>}
            {line && <span>{line}</span>}
        </address>
    );
}

export function fieldText(form: FormData, key: string) {
    const value = form.get(key);
    return typeof value === 'string' ? value.trim() : '';
}

// Keep the current view when returning from a record or reloading this tab.
export function useSalesToggle(c: Ctx, name: string) {
    const [value, setValue] = useSalesFilter(c, name);
    return [
        value === 'true',
        (next: boolean) => setValue(next ? 'true' : ''),
    ] as const;
}

export function useSalesFilter(c: Ctx, name: string) {
    const key = [
        'sales',
        c.organization.id,
        c.currentMemberId,
        c.view,
        name,
    ].join(':');
    const [value, setValue] = useState(() => {
        try {
            return sessionStorage.getItem(key) ?? '';
        } catch {
            return '';
        }
    });
    return [
        value,
        (next: string) => {
            setValue(next);
            try {
                if (!next) sessionStorage.removeItem(key);
                else sessionStorage.setItem(key, next);
            } catch {
                /* Storage may be disabled. The in-memory filter still works. */
            }
        },
    ] as const;
}
