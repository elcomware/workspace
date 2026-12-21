import type { CountryChoice, Entity } from './types';

export const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

export const readQuery = () =>
    new URLSearchParams(
        typeof window === 'undefined' ? '' : window.location.search,
    );

export function resolveSelected(
    entities: Entity[],
    raw: string | null,
): number | null {
    if (raw === 'none' || raw === '0') return null;
    const id = Number(raw);
    if (raw && Number.isInteger(id) && entities.some((e) => e.id === id)) {
        return id;
    }
    return entities.find((e) => e.is_primary)?.id ?? entities[0]?.id ?? null;
}

export function replaceQuery(update: (params: URLSearchParams) => void) {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    update(params);
    const qs = params.toString();
    window.history.replaceState(
        {},
        '',
        window.location.pathname + (qs ? `?${qs}` : ''),
    );
}

export function countryName(countries: CountryChoice[], code: string) {
    return countries.find((c) => c.code === code)?.name ?? code;
}

export function legalFormName(value: string) {
    return value === 'OTHER' ? 'Other' : value;
}

export function ruleLabel(verified: boolean) {
    return verified ? 'Checked by an accountant' : 'Not yet checked';
}
