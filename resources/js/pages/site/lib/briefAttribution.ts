// Small allowlist matching WebsiteController's known brief sources. Never
// forward a raw URL, custom query field, workspace route or visitor history.
const knownSourcePaths = new Set([
    'home',
    'services',
    'services/identity',
    'services/technology',
    'services/environment',
    'work',
    'work/school',
    'work/library',
    'work/ngo',
    'work/reception',
    'insights',
    'insights/brand-guide',
    'insights/handoffs',
    'insights/shared-desk',
    'about',
    'products',
    'sectors',
    'privacy',
    'concepts',
    'concepts/studio',
    'concepts/work',
    'concepts/institution',
    'pricing',
    'resources',
    'discover',
    'develop',
    'deploy',
    'letterhead',
    'contact',
    'careers',
]);
const uuid =
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const token = /^[a-z0-9][a-z0-9_-]{0,63}$/i;

const acquisitionFields = [
    ['utm_source', 'utmSource'],
    ['utm_medium', 'utmMedium'],
    ['utm_campaign', 'utmCampaign'],
] as const;

/** The same explicit, bounded fields used by the Contact brief submission. */
export function briefAcquisitionQuery(search: URLSearchParams) {
    const allowed = new URLSearchParams();
    const campaign = search.get('campaign');
    if (campaign && uuid.test(campaign))
        allowed.set('campaign', campaign.toLowerCase());
    for (const [query] of acquisitionFields) {
        const value = search.get(query);
        if (value && token.test(value)) allowed.set(query, value.toLowerCase());
    }
    return allowed;
}

const offerAlias = /^[a-zA-Z0-9-]{1,48}$/;

/** Only a single exact pair bound to the current Contact selection. */
export function briefOfferSourceQuery(
    search: URLSearchParams,
    selected: readonly string[] = (search.get('offers') ?? '').split(','),
) {
    const allowed = new URLSearchParams();
    const aliases = search.getAll('from_offer');
    const languages = search.getAll('from_offer_lang');
    const alias = aliases[0];
    const lang = languages[0];
    if (
        aliases.length === 1 &&
        languages.length === 1 &&
        offerAlias.test(alias) &&
        (lang === 'en' || lang === 'fr') &&
        selected.includes(alias)
    ) {
        allowed.set('from_offer', alias);
        allowed.set('from_offer_lang', lang);
    }
    return allowed;
}

export function briefAttribution(
    search: URLSearchParams,
    referrer: string,
    siteOrigin: string,
    selected: readonly string[] = [],
) {
    const tracking: Record<string, string> = {};
    const allowed = briefAcquisitionQuery(search);
    const campaign = allowed.get('campaign');
    if (campaign) tracking.campaignCode = campaign;
    for (const [query, key] of acquisitionFields) {
        const value = allowed.get(query);
        if (value) tracking[key] = value;
    }

    try {
        const source = new URL(referrer);
        if (source.origin === siteOrigin) {
            const match = /^\/(en|fr)(?:\/([^?#]*?))?\/?$/.exec(
                source.pathname,
            );
            if (match) {
                const page = match[2] || 'home';
                if (knownSourcePaths.has(page)) tracking.sourcePage = page;
                else if (/^offers\/[a-zA-Z0-9-]{1,48}$/.test(page)) {
                    tracking.sourcePage = page;
                    tracking.sourceLanguage = match[1];
                }
            }
        } else if (
            ['https:', 'http:'].includes(source.protocol) &&
            !source.username &&
            !source.password &&
            source.hostname.includes('.') &&
            !/^[0-9.]+$/.test(source.hostname)
        ) {
            tracking.referrerOrigin = source.origin;
        }
    } catch {
        // Privacy settings may leave the referrer blank.
    }
    if (!referrer || tracking.sourcePage === 'contact') {
        const carried = briefOfferSourceQuery(search, selected);
        const alias = carried.get('from_offer');
        const lang = carried.get('from_offer_lang');
        if (alias && lang) {
            tracking.sourcePage = 'offers/' + alias;
            tracking.sourceLanguage = lang;
        }
    }
    return tracking;
}
