import { makeFormatter } from '@/lib/format';

export type FixedRequestReview = {
    title: string;
    scope: string;
    terms: string;
    terms_version: string;
    currency: string;
    minor_units: number;
    net: string;
    tax: string;
    total: string;
    effective_to: string | null;
    version: string;
};

export function fixedRequestFormatter(lang: string, currency: string) {
    return makeFormatter(
        lang === 'fr' ? 'fr-TG' : 'en-GB',
        'Africa/Lome',
        currency,
    );
}
