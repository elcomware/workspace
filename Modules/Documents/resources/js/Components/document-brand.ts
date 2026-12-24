import { brandLogo, brandMark } from '@/lib/media-slots';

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
    tagline?: string | null;
    ink: string;
    accent: string;
    typeface: 'Georgia' | 'Arial' | 'Cambria';
    layout: 'Classic' | 'Band' | 'Editorial';
    logoMedia?:
        | import('@/components/design-system/MediaPicker').MediaRef
        | null;
    logo: string;
}

export interface Draft {
    attachments?: import('@/components/design-system/MediaPicker').MediaRef[];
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
    internalReference: string | null;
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
    officialStationery: boolean;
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

const standardFooter =
    'Building customised solutions that help people work better.';

// The logo wordmark can extend wider when its preferred font is unavailable
// inside the SVG image. Leave room past the final letter in all output formats.
export const officialLogoCrop = {
    width: 2000,
    height: 520,
    x: 90,
    y: 140,
    w: 1760,
    h: 228,
};

// Both horizontal assets use the same coordinate system. Their wordmark starts
// at x=530; an inset accounts for the first letter's visible side bearing.
export const officialWordmark = {
    x: 538,
    taglineWidth: 1030,
    taglineBaseline: 432,
    lockupHeight: 320,
};

export const officialWordmarkOffset =
    (officialWordmark.x - officialLogoCrop.x) / officialLogoCrop.w;

export const legacyStationery = (brand: Brand): Brand =>
    brand.tagline
        ? { ...brand, tagline: undefined, footer: standardFooter }
        : brand;

export function standardBrands(
    contact: StudioContact,
    locale: string,
): Brand[] {
    const letter: Brand = {
        id: 'classic',
        name: 'Stationery',
        organisation: contact.organisation || 'Elcomware',
        address: contact.address ?? '',
        contact: [contact.email, contact.phone].filter(Boolean).join('   ·   '),
        footer:
            contact.officialStationery && locale === 'fr'
                ? 'Des solutions sur mesure pour mieux travailler.'
                : standardFooter,
        logo: 'mark',
        ...(contact.officialStationery
            ? {
                  tagline:
                      locale === 'fr'
                          ? 'Pensé pour votre métier'
                          : 'Built for how you work',
              }
            : {}),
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

type StarterContent = Pick<Template, 'title' | 'body' | 'closing'>;

// Keep sample prose inside Document Studio instead of the shared UI translations.
const frenchStarterContent = {
    Letter: {
        title: 'Confirmation de nos prochaines étapes',
        body: 'Bonjour {{recipient}},\n\nMerci de nous avoir présenté le fonctionnement de votre équipe. Nous avons convenu de concentrer le travail sur la priorité suivante.\n\n{{objective}}\n\nMerci de nous indiquer qui pourra relire la première version et à quelle date.',
        closing: 'Cordialement,',
    },
    Email: {
        title: 'Suivi pour {{organisation}}',
        body: 'Bonjour {{recipient}},\n\nJe reviens vers vous au sujet de votre demande.\n\n{{objective}}\n\nPour préparer notre échange, pourriez-vous nous transmettre un exemple de votre méthode actuelle ?',
        closing: 'Bien cordialement,',
    },
    Report: {
        title: '{{project}}',
        body: '## Point sur le projet\n{{progress}}\n\n## Travaux réalisés\n{{completed}}\n\n## Risques et décisions\n{{risks}}\n\n## Prochaine étape\n{{next}}',
        closing: 'Préparé par',
    },
    Publication: {
        title: 'Comment tester un poste de travail partagé',
        body: '## Commencez par une tâche courante\nDemandez à deux collègues travaillant à des horaires différents d’effectuer la même tâche au même poste. Observez ce que chacun déplace ou règle avant de commencer.\n\n## Notez les différences\n- Quelles commandes sont difficiles à atteindre ?\n- Chacun peut-il régler le siège et l’écran sans aide ?\n- L’un des deux doit-il demander un outil manquant ?\n\n## Essayez une amélioration\nModifiez un seul élément. Répétez l’essai avec les deux collègues et demandez-leur s’il faut conserver ce changement.',
        closing: 'Rédigé par',
    },
    Proposal: {
        title: 'Proposition pour {{organisation}}',
        body: '## Vos besoins\n{{objective}}\n\n## Périmètre et honoraires\n{{items}}\n\n## Conditions et calendrier\n{{terms}}\n\n## Prochaine étape\nMerci de confirmer le périmètre proposé et de nous indiquer qui validera le travail.',
        closing: 'Préparé par',
    },
    'Offer letter': {
        title: 'Offre d’emploi',
        body: 'Bonjour {{recipient}},\n\nNous avons le plaisir de vous proposer le poste de [role] dans [unit], à compter du [date].\n\n## Rémunération et avantages\n[Salaire de base, indemnités et avantages convenus.]\n\n## Réponse\nMerci de lire les conditions jointes et de nous transmettre votre réponse au plus tard le [date].',
        closing: 'Sincères salutations,',
    },
    Contract: {
        title: 'Conditions d’engagement',
        body: '## Parties\n[Noms et adresses des deux parties.]\n\n## Périmètre et responsabilités\n[Services convenus, dates, modalités de relecture et critères d’achèvement.]\n\n## Conditions commerciales\n[Conditions approuvées.]\n\n## Signatures\n[Signataires autorisés, signatures et dates.]',
        closing: 'Soumis à la relecture par',
    },
    Payslip: {
        title: 'Bulletin de paie',
        body: '## Période de paie\n[Dates de début et de fin.]\n\n## Gains\n[Salaire de base et indemnités.]\n\n## Retenues\n[Retenues détaillées.]\n\n## Net à payer\n[Montant approuvé et référence de paiement.]',
        closing: 'Préparé par',
    },
} satisfies Record<Format, StarterContent>;

/** Only built-in values seed a new draft; stored templates are always user content. */
export function starterContent(
    template: Template,
    locale: string,
): StarterContent {
    const builtin = starters.find((starter) => starter === template);

    if (locale === 'fr' && builtin) {
        return frenchStarterContent[builtin.kind];
    }

    return {
        title: template.title,
        body: template.body,
        closing: template.closing,
    };
}

export const usesOfficialLockup = (brand: Brand) =>
    brand.logo === 'mark' && Boolean(brand.tagline);

export const separateOrganisationName = (brand: Brand) =>
    brand.organisation.trim().toLowerCase() === 'elcomware'
        ? ''
        : brand.organisation;

export const markURL = (brand: Brand, inverse = false) =>
    usesOfficialLockup(brand)
        ? brandLogo(inverse)
        : brand.logo === 'mark'
          ? brandMark()
          : brand.logo;
