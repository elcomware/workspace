export type CountryChoice = {
    code: string;
    name: string;
    currency: string | null;
    framework: string;
    status: string;
    verified: boolean;
};

export type AccountingWindow = {
    start: string;
    end: string;
    startMonth: number;
    confirmed: boolean;
};

export type EntityAccountingSummary = {
    state: 'unconfirmed' | 'unavailable' | 'confirmed' | 'projected';
    current: AccountingWindow | null;
};

export type Entity = {
    id: number;
    name: string;
    legal_form: string;
    country: string;
    currency: string;
    pack_code: string;
    fiscal_year_start_month: number;
    accounting_calendar: EntityAccountingSummary;
    tax_id: string | null;
    registration_number: string | null;
    is_primary: boolean;
    address: string | null;
};

export type Props = {
    organization: {
        id: number;
        name: string;
        slug: string;
        currency: string;
    };
    entities: Entity[];
    countries: CountryChoice[];
    legalForms: string[];
};
