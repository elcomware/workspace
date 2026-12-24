/** Catalog and estimate arithmetic stays in XOF. Rates are set by the publisher. */
export interface LocaleConfig {
    id: string;
    tag: string;
    label: string;
    source: 'en' | 'fr';
    enabled: boolean;
    dir: 'ltr' | 'rtl';
    numbering: string;
    grouping: boolean;
    decimal: string;
    group: string;
    minimum: number;
    maximum: number;
    percent: number;
    currency: string;
    currencyDisplay: 'code' | 'symbol' | 'narrowSymbol' | 'name';
    rate: number;
    currencyDigits: number;
    dateStyle: 'short' | 'medium' | 'long' | 'full';
    hourCycle: 'h12' | 'h23';
    calendar: string;
    zone: string;
    firstDay: number;
    dictionary: Record<string, string>;
}

export function regionalDefaults(input: string): LocaleConfig {
    const locale = new Intl.Locale(input.trim());
    const tag = locale.toString();
    const number = new Intl.NumberFormat(tag).resolvedOptions();
    const dateTime = new Intl.DateTimeFormat(tag, {
        hour: 'numeric',
    }).resolvedOptions();
    const script = locale.maximize().script || '';
    const rightToLeft = /^(Arab|Hebr|Thaa|Nkoo|Adlm|Syrc|Rohg|Samr)$/.test(
        script,
    );
    const english = locale.language === 'en';
    const french = locale.language === 'fr';
    const name =
        new Intl.DisplayNames([tag], { type: 'language' }).of(tag) || tag;
    const info = locale as Intl.Locale & {
        getWeekInfo?: () => { firstDay: number };
        weekInfo?: { firstDay: number };
    };
    return {
        id: tag.toLowerCase(),
        tag,
        label: name[0].toLocaleUpperCase(tag) + name.slice(1),
        source: french ? 'fr' : 'en',
        dir: rightToLeft ? 'rtl' : 'ltr',
        enabled: true,
        numbering: number.numberingSystem,
        grouping: true,
        decimal: '',
        group: '',
        minimum: 0,
        maximum: 2,
        percent: 1,
        currency: 'XOF',
        currencyDisplay: 'symbol',
        rate: 1,
        currencyDigits: 0,
        dateStyle: 'long',
        hourCycle: dateTime.hour12 ? 'h12' : 'h23',
        calendar: dateTime.calendar,
        zone: 'Africa/Lome',
        firstDay:
            info.getWeekInfo?.().firstDay ??
            info.weekInfo?.firstDay ??
            (english && locale.region === 'US' ? 7 : 1),
        dictionary: {},
    };
}

export const defaultLocales: LocaleConfig[] = [
    { ...regionalDefaults('en-GB'), id: 'en', label: 'English' },
    { ...regionalDefaults('fr-TG'), id: 'fr', label: 'Français' },
    {
        ...regionalDefaults('ar-EG'),
        id: 'ar',
        label: 'العربية',
        dir: 'rtl',
        numbering: 'arab',
        zone: 'Africa/Cairo',
        firstDay: 6,
    },
];

export function localeFormats(c: LocaleConfig) {
    const options = { numberingSystem: c.numbering, useGrouping: c.grouping };
    const precision = (digits: number) => ({
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });
    const decimal = new Intl.NumberFormat(c.tag, {
        ...options,
        minimumFractionDigits: c.minimum,
        maximumFractionDigits: c.maximum,
    });
    const percent = new Intl.NumberFormat(c.tag, {
        ...options,
        ...precision(c.percent),
        style: 'percent',
    });
    const currency = new Intl.NumberFormat(c.tag, {
        ...options,
        ...precision(c.currencyDigits),
        style: 'currency',
        currency: c.currency,
        currencyDisplay: c.currencyDisplay,
    });
    const xof = new Intl.NumberFormat(c.tag, {
        ...options,
        ...precision(0),
        style: 'currency',
        currency: 'XOF',
        currencyDisplay: 'code',
    });
    const render = (fmt: Intl.NumberFormat, n: number) =>
        fmt
            .formatToParts(n)
            .map(({ type, value }) => {
                if (type === 'decimal') return c.decimal || value;
                if (type === 'group') return c.group || value;
                if (
                    type === 'currency' &&
                    c.currency === 'XOF' &&
                    ['symbol', 'narrowSymbol'].includes(c.currencyDisplay) &&
                    !c.tag.startsWith('ar')
                )
                    return 'FCFA';
                return value;
            })
            .join('');
    const cal = { calendar: c.calendar, numberingSystem: c.numbering };
    const date = new Intl.DateTimeFormat(c.tag, {
        ...cal,
        dateStyle: c.dateStyle,
        timeZone: c.zone,
    });
    // A date-only deadline is a calendar day, never a timestamp to shift across borders.
    const day = new Intl.DateTimeFormat(c.tag, {
        ...cal,
        dateStyle: c.dateStyle,
        timeZone: 'UTC',
    });
    const time = new Intl.DateTimeFormat(c.tag, {
        ...cal,
        timeStyle: 'short',
        timeZone: c.zone,
        hourCycle: c.hourCycle,
    });
    const weekday = new Intl.DateTimeFormat(c.tag, {
        ...cal,
        weekday: 'short',
        timeZone: 'UTC',
    });
    const digits = new Intl.NumberFormat(c.tag, {
        ...options,
        useGrouping: false,
    });
    return {
        number: (v: number) => render(decimal, v),
        percent: (v: number) => render(percent, v),
        money: (v: number) =>
            c.currency === 'XOF'
                ? render(currency, v)
                : '≈ ' +
                  render(currency, v * c.rate) +
                  ' (' +
                  render(xof, v) +
                  ')',
        date: (v: string) =>
            (/^\d{4}-\d\d-\d\d$/.test(v) ? day : date).format(new Date(v)),
        time: (v: string) => time.format(new Date(v)),
        digits: (v: string) =>
            v.replace(/[0-9]/g, (digit) => digits.format(Number(digit))),
        week: Array.from({ length: 7 }, (_, i) =>
            weekday.format(Date.UTC(2026, 0, 4 + c.firstDay + i)),
        ),
    };
}
// Public routes use two supported locale defaults. Share the same formatter
// between SSR, React and dynamically rendered tool values.
const publicFormatCache = new Map<string, ReturnType<typeof localeFormats>>();
export function publicFormats(lang: 'en' | 'fr') {
    const cached = publicFormatCache.get(lang);
    if (cached) return cached;
    const config =
        defaultLocales.find((locale) => locale.id === lang) ??
        defaultLocales[0];
    const formats = localeFormats(config);
    publicFormatCache.set(lang, formats);
    return formats;
}

export const phraseKey = (text: string) => text.replace(/\s+/g, ' ').trim();
export const publicPath = (c: LocaleConfig) =>
    '/' +
    c.source +
    '/' +
    (c.id === c.source ? '' : '?locale=' + encodeURIComponent(c.id));
