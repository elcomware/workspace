import { brandMark } from '@/lib/media-slots';

export const formats = [
    'Letter',
    'Email',
    'Report',
    'Publication',
    'Proposal',
    'Offer letter',
    'Contract',
    'Payslip',
] as const;

export type Format = (typeof formats)[number];

/** Presentation only: changing formats never rewrites authored or merged content. */
const formatPresentations = {
    Letter: {
        key: 'letter',
        description: 'Formal correspondence and decisions',
    },
    Email: { key: 'email', description: 'A short follow-up or response' },
    Report: { key: 'report', description: 'Progress, risks and milestones' },
    Publication: {
        key: 'publication',
        description: 'Editorial guides and resources',
    },
    Proposal: { key: 'proposal', description: 'Scope, fees and next steps' },
    'Offer letter': { key: 'offer', description: 'A formal employment offer' },
    Contract: { key: 'contract', description: 'Engagement terms for review' },
    Payslip: {
        key: 'payslip',
        description: 'A record of earnings and deductions',
    },
} satisfies Record<Format, { key: string; description: string }>;

export function formatPresentation(kind: string) {
    return Object.hasOwn(formatPresentations, kind)
        ? formatPresentations[kind as Format]
        : formatPresentations.Letter;
}

export interface Brand {
    uses?: Format[];
    id: string;
    name: string;
    organisation: string;
    address: string;
    contact: string;
    footer: string;
    ink: string;
    accent: string;
    typeface: 'Georgia' | 'Arial' | 'Cambria';
    layout: 'Classic' | 'Band' | 'Editorial';
    logoMedia?: import('@/components/v11/MediaPicker').MediaRef | null;
    logo: string;
}

export interface Draft {
    attachments?: import('@/components/v11/MediaPicker').MediaRef[];
    imported?: boolean;
    kind: Format;
    title: string;
    recipient: string;
    email: string;
    body: string;
    date: string;
    reference: string;
    signer: string;
    role: string;
    closing: string;
    brand: Brand;
}

export type Incoming = Pick<Draft, 'title' | 'body'> &
    Partial<Pick<Draft, 'kind' | 'recipient' | 'email' | 'reference'>>;

export interface Revision {
    number: number;
    at: string;
    by: string;
    draft: Omit<Draft, 'brand'> & { brand: Brand | null };
}

export interface DocumentRecord {
    mediaSpace?: string;
    id: string;
    owner: number;
    ownerName: string;
    revisions: Revision[];
    status: 'Draft' | 'Ready' | 'Approved' | 'Archived';
}

export interface Template {
    id: string;
    name: string;
    kind: Format;
    title: string;
    body: string;
    closing: string;
    brandId: string;
    revision?: number;
}

export interface StudioContact {
    organisation: string;
    address: string;
    email: string;
    phone: string;
}

export interface MergeSource {
    key: string;
    label: string;
    email: string;
    fields: Record<string, string>;
}

export interface MergeGroup {
    name: string;
    rows: MergeSource[];
}

export function standardBrands(contact: StudioContact): Brand[] {
    const letter: Brand = {
        id: 'classic',
        name: 'Stationery',
        organisation: contact.organisation || 'Elcomware',
        address: contact.address ?? '',
        contact: [contact.email, contact.phone].filter(Boolean).join('   ·   '),
        footer: 'Building customised solutions that help people work better.',
        logo: 'mark',
        ink: '#202932',
        accent: '#D4A853',
        typeface: 'Georgia',
        layout: 'Classic',
    };
    return [
        letter,
        {
            ...letter,
            id: 'brief',
            name: 'Project briefs',
            layout: 'Band',
            typeface: 'Arial',
            ink: '#192734',
            accent: '#D4A853',
        },
        {
            ...letter,
            id: 'journal',
            name: 'Studio publications',
            layout: 'Editorial',
            ink: '#273e3b',
            accent: '#D4A853',
            typeface: 'Cambria',
        },
    ];
}

export const starters: Template[] = [
    {
        id: 'letter',
        kind: 'Letter',
        name: 'Business letter',
        title: 'Confirming our next steps',
        body: 'Dear {{recipient}},\n\nThank you for walking us through your team’s work. We have agreed to concentrate on the following priority.\n\n{{objective}}\n\nPlease let us know who can review the first version and which date would work for you.',
        closing: 'Kind regards,',
        brandId: 'classic',
    },
    {
        id: 'email',
        kind: 'Email',
        name: 'Follow-up email',
        title: 'A follow-up for {{organisation}}',
        body: 'Hello {{recipient}},\n\nI’m following up on your request.\n\n{{objective}}\n\nCould you share an example of the current process so we can prepare for our discussion?',
        closing: 'Best wishes,',
        brandId: 'classic',
    },
    {
        id: 'report',
        kind: 'Report',
        name: 'Progress report',
        title: '{{project}}',
        body: '## Project update\n{{progress}}\n\n## Work completed\n{{completed}}\n\n## Risks and decisions\n{{risks}}\n\n## Next milestone\n{{next}}',
        closing: 'Prepared by',
        brandId: 'brief',
    },
    {
        id: 'publication',
        kind: 'Publication',
        name: 'Practical guide',
        title: 'How to test a shared workstation',
        body: '## Begin with one everyday task\nAsk two colleagues on different shifts to complete the same task at the same workstation. Watch what each person moves or adjusts before starting.\n\n## Record the difference\n- Which controls are hard to reach?\n- Can people adjust the seat and screen without help?\n- Does either person have to ask for a missing tool?\n\n## Test one improvement\nChange one thing. Repeat the exercise with both colleagues and ask whether the change should stay.',
        closing: 'Written by',
        brandId: 'journal',
    },
    {
        id: 'proposal',
        kind: 'Proposal',
        name: 'Service proposal',
        title: 'Proposal for {{organisation}}',
        body: '## What you need\n{{objective}}\n\n## Scope and fees\n{{items}}\n\n## Terms and timing\n{{terms}}\n\n## Next step\nPlease confirm the proposed scope and name the colleague who will sign off the work.',
        closing: 'Prepared by',
        brandId: 'brief',
    },
    {
        id: 'offer',
        kind: 'Offer letter',
        name: 'Employment offer',
        title: 'Offer of employment',
        body: 'Dear {{recipient}},\n\nWe are pleased to offer you the position of [role] in [unit], starting on [date].\n\n## Remuneration and benefits\n[Agreed base pay, allowances and benefits.]\n\n## Response\nPlease review the attached terms and send your response by [date].',
        closing: 'Yours sincerely,',
        brandId: 'classic',
    },
    {
        id: 'contract',
        kind: 'Contract',
        name: 'Agreement',
        title: 'Terms of engagement',
        body: '## Parties\n[Names and addresses of both parties.]\n\n## Scope and responsibilities\n[Agreed services, dates, review process and completion criteria.]\n\n## Commercial terms\n[Approved terms and conditions.]\n\n## Signatures\n[Authorised signatories, signatures and dates.]',
        closing: 'Prepared for review by',
        brandId: 'classic',
    },
    {
        id: 'payslip',
        kind: 'Payslip',
        name: 'Pay statement',
        title: 'Pay statement',
        body: '## Pay period\n[Start and end dates]\n\n## Earnings\n[Base pay and allowances]\n\n## Deductions\n[Itemised deductions]\n\n## Net pay\n[Approved amount and payment reference]',
        closing: 'Prepared by',
        brandId: 'brief',
    },
];

export const markURL = (brand: Brand) =>
    brand.logo === 'mark' ? brandMark() : brand.logo;
