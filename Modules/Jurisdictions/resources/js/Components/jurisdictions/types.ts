export type Pack = {
    code: string;
    kind: string;
    parent_code: string | null;
    name: string;
    country: string | null;
    currency: string | null;
    framework: string;
    status: string;
    verified: boolean;
    source: string | null;
    verified_by: string | null;
    verified_at: string | null;
};

export type ChainPack = {
    code: string;
    kind: string;
    parent_code: string | null;
    name: string;
    framework: string;
    status: string;
    verified: boolean;
};

export type Account = {
    code: string;
    name_fr: string;
    name_en: string | null;
    class: number;
    category: string;
    normal_side: string;
    parent_code: string | null;
    postable: boolean;
    role: string | null;
    section: string | null;
};

export type TaxRateRow = {
    code: string;
    name: string;
    kind: string;
    rate: string | null;
    effective_from: string | null;
};

export type ObligationRow = {
    code: string;
    name: string;
    authority: string | null;
    frequency: string | null;
    due_rule: string | null;
    source: string | null;
    pack_code: string;
};

export type ReviewEntity = {
    id: number;
    name: string;
    country: string;
    packCode: string;
};

export type Review = {
    recordedAt: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    sourceReference: string;
    referenceSource: string | null;
    referenceVersion: string;
    referenceChanged: boolean;
    intervalState: 'current' | 'future' | 'expired';
};

export type SelectedPack = {
    summary: Pack;
    chain: ChainPack[];
    accounts: Account[];
    taxRates: TaxRateRow[];
    obligations: ObligationRow[];
    review: Review | null;
};

export type Props = {
    organization: {
        id: number;
        name: string;
        slug: string;
        currency: string;
    };
    packs: Pack[];
    selected: SelectedPack | null;
    entity: ReviewEntity | null;
    entities: ReviewEntity[];
    canRecordReview: boolean;
};
