import { useEffect, useState } from 'react';
import type { DataServerState } from '@/components/design-system/DataTable';
import type { Lead, Stage } from './sales-model';
export type AccountChoice = {
    id: number;
    name: string;
    kind: string;
    status: string;
    short_code?: string | null;
};
type Account = AccountChoice & {
    website: string | null;
    country: string | null;
    owner_name: string | null;
    client_number: string | null;
    short_code: string | null;
};
type Contact = {
    id: number;
    account_id: number;
    name: string;
    email: string | null;
    phone: string | null;
    job_title: string | null;
    consent_at: string | null;
};
export type RelatedEnquiry = {
    id: string;
    title: string;
    summary: string;
    stage: Stage;
    date: string;
};
export type Profile = {
    contact: Contact | null;
    account: Account | null;
    lead: RelatedEnquiry | null;
    people: Contact[];
    people_count: number;
    enquiries: RelatedEnquiry[];
    enquiry_count: number;
    contact_enquiries: RelatedEnquiry[];
    contact_enquiry_count: number;
};
export type Row = Lead & { contactOnly?: boolean };
export type ContactPage = {
    state: DataServerState;
    ids: string[];
    counts: Record<string, number>;
};

export const stageLabel = (stage: string) =>
    ['Discovery', 'Won', 'Lost'].includes(stage)
        ? 'Sales stage: ' + stage
        : stage;
export const kindLabel = (value: string) =>
    (
        {
            client: 'Client',
            institution: 'Institution',
            public: 'Public organisation',
            company: 'Company',
            nonprofit: 'Nonprofit',
            individual: 'Individual',
            partner: 'Partner',
            other: 'Other',
        } as Record<string, string>
    )[value] ?? value;
export const statusLabel = (value: string) =>
    (
        {
            active: 'Active',
            prospect: 'Prospect',
            inactive: 'Inactive',
        } as Record<string, string>
    )[value] ?? value;
export function safeWebsite(value: string) {
    try {
        const url = new URL(value.includes('://') ? value : 'https://' + value);
        return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}
export function countryName(code: string, locale: string) {
    try {
        return (
            new Intl.DisplayNames([locale], { type: 'region' }).of(code) ?? code
        );
    } catch {
        return code;
    }
}
export function useProfile(base: string, id: string, revision: number) {
    const [loaded, setLoaded] = useState<{
        id: string;
        profile: Profile;
    } | null>(null);
    const [state, setState] = useState<'loading' | 'ready' | 'error'>(
        'loading',
    );
    useEffect(() => {
        setLoaded(null);
        if (!id) {
            setState('ready');
            return;
        }
        setState('loading');
        const controller = new AbortController();
        fetch(base + '/directory/profile/' + encodeURIComponent(id), {
            signal: controller.signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        })
            .then(async (response) => {
                if (!response.ok) throw Error('profile');
                return (await response.json()) as Profile;
            })
            .then((next) => {
                if (!controller.signal.aborted) {
                    setLoaded({ id, profile: next });
                    setState('ready');
                }
            })
            .catch(() => {
                if (!controller.signal.aborted) setState('error');
            });
        return () => controller.abort();
    }, [base, id, revision]);
    return {
        profile: loaded?.id === id ? loaded.profile : null,
        state:
            loaded?.id === id
                ? state
                : !id
                  ? 'ready'
                  : state === 'error'
                    ? 'error'
                    : 'loading',
    };
}
export function useAccountChoices(
    base: string,
    selected: AccountChoice | null,
) {
    const [search, setSearch] = useState('');

    const [result, setResult] = useState<{
        accounts: AccountChoice[];
        more: boolean;
    }>({ accounts: [], more: false });
    const [state, setState] = useState<'loading' | 'ready' | 'error'>(
        'loading',
    );
    useEffect(() => {
        const controller = new AbortController();
        setState('loading');
        const timer = setTimeout(
            () => {
                const query = new URLSearchParams({ search, page: '1' });
                fetch(base + '/directory/accounts?' + query.toString(), {
                    signal: controller.signal,
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                })
                    .then(async (response) => {
                        if (!response.ok) throw Error('accounts');
                        return (await response.json()) as typeof result;
                    })
                    .then((next) => {
                        if (!controller.signal.aborted) {
                            setResult(next);
                            setState('ready');
                        }
                    })
                    .catch(() => {
                        if (!controller.signal.aborted) {
                            setResult({ accounts: [], more: false });
                            setState('error');
                        }
                    });
            },
            search ? 250 : 0,
        );
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [base, search]);
    const items =
        selected &&
        !result.accounts.some((account) => account.id === selected.id)
            ? [selected, ...result.accounts]
            : result.accounts;
    return { items, state, more: result.more, search: setSearch };
}

// ISO 3166-1 alpha-2 country codes; names are localized by the runtime.
const countryCodes =
    'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(
        ' ',
    );
export function countryChoices(locale: string) {
    return countryCodes
        .map((value) => ({
            value,
            label: countryName(value, locale) + ' (' + value + ')',
        }))
        .sort((a, b) => a.label.localeCompare(b.label, locale));
}
