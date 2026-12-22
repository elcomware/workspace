export interface LocaleConfig {
    id: string;
    tag: string;
    label: string;
    fallback: string;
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

const whole = (n: number, max = 8) => Number.isInteger(n) && n >= 0 && n <= max;
const separators = ['', '.', ',', ' ', '\u00a0', '\u202f', '’', "'", '٫', '٬'];
const safeKey = (s: string) =>
    typeof s === 'string' &&
    !['__proto__', 'constructor', 'prototype'].includes(s);

export function regionalDefaults(
    input: string,
    fallbackId: string,
): LocaleConfig {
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
    const name =
        new Intl.DisplayNames([tag], { type: 'language' }).of(tag) || tag;
    const info = locale as Intl.Locale & {
        getWeekInfo?: () => { firstDay: number };
        weekInfo?: { firstDay: number };
    };
    return {
        id: 'new-' + tag.toLowerCase().replace(/[^a-z0-9-]/g, '-'),
        tag,
        label: name[0].toLocaleUpperCase(tag) + name.slice(1),
        fallback: fallbackId,
        enabled: true,
        dir: rightToLeft ? 'rtl' : 'ltr',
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
        week: Array.from({ length: 7 }, (_, i) =>
            weekday.format(Date.UTC(2026, 0, 4 + c.firstDay + i)),
        ),
    };
}

export const phraseKey = (text: string) => text.replace(/\s+/g, ' ').trim();

export function localeIssue(c: LocaleConfig): string {
    if (
        !c ||
        typeof c.id !== 'string' ||
        !/^(\d+|new-[a-z0-9-]{2,50})$/.test(c.id)
    )
        return 'Choose a locale tag such as pt-BR.';
    if (typeof c.label !== 'string' || !c.label.trim() || c.label.length > 60)
        return 'Give the language a short display name.';
    if (typeof c.enabled !== 'boolean' || !['rtl', 'ltr'].includes(c.dir))
        return 'Choose the text direction and source language.';
    if (
        typeof c.tag !== 'string' ||
        !/^[a-zA-Z]{2,8}(-[a-zA-Z0-9]{1,8})*$/.test(c.tag)
    )
        return 'Use a locale tag such as pt-BR.';
    try {
        if (
            !Intl.NumberFormat.supportedLocalesOf([c.tag]).length ||
            !Intl.DateTimeFormat.supportedLocalesOf([c.tag]).length
        )
            return 'This language is unavailable here. Try a supported regional variant.';
    } catch {
        return 'The language tag is invalid. Try pt-BR or ar-EG.';
    }
    try {
        const numbers = new Intl.NumberFormat(c.tag, {
            numberingSystem: c.numbering,
        });
        const dates = new Intl.DateTimeFormat(c.tag, {
            calendar: c.calendar,
            timeZone: c.zone,
        });
        if (
            numbers.resolvedOptions().numberingSystem !== c.numbering ||
            dates.resolvedOptions().calendar !== c.calendar
        )
            return 'Choose a supported numeral system and calendar.';
        const sample = numbers.formatToParts(1234567.8);
        const symbol = (part: string) =>
            sample.find((x) => x.type === part)?.value;
        if (
            !separators.includes(c.decimal) ||
            !separators.includes(c.group) ||
            typeof c.grouping !== 'boolean'
        )
            return 'Use recognised decimal and thousands separators.';
        if (
            c.grouping &&
            (c.decimal || symbol('decimal')) === (c.group || symbol('group'))
        )
            return 'The decimal and grouping separators must differ.';
    } catch {
        return 'Choose a valid time zone, numeral system and calendar.';
    }
    if (
        !whole(c.minimum) ||
        !whole(c.maximum) ||
        c.minimum > c.maximum ||
        !whole(c.percent) ||
        !whole(c.currencyDigits)
    )
        return 'Choose 0 to 8 fractional digits. The minimum cannot exceed the maximum.';
    if (
        typeof c.currency !== 'string' ||
        !/^[A-Z]{3}$/.test(c.currency) ||
        !['symbol', 'code', 'name', 'narrowSymbol'].includes(c.currencyDisplay)
    )
        return 'Use a three-letter currency code.';
    if (
        !Number.isFinite(c.rate) ||
        c.rate <= 0 ||
        c.rate > 1e12 ||
        (c.currency === 'XOF' && c.rate !== 1)
    )
        return 'Enter a positive display rate per 1 XOF. XOF itself always uses 1.';
    if (
        !['short', 'medium', 'long', 'full'].includes(c.dateStyle) ||
        !['h12', 'h23'].includes(c.hourCycle) ||
        !whole(c.firstDay, 7) ||
        c.firstDay < 1
    )
        return 'Choose a date format, clock and first day of the week.';
    const dict = c.dictionary ?? {};
    if (
        Object.entries(dict).some(
            ([key, value]) =>
                !key.trim() ||
                !safeKey(key) ||
                key.length > 6000 ||
                typeof value !== 'string' ||
                value.length > 6000,
        )
    )
        return 'Check each translation. A phrase may contain up to 6,000 characters.';
    return '';
}

export function listIssue(
    list: LocaleConfig[],
    defaultLocaleId: string,
    translate?: (key: string, values?: Record<string, string>) => string,
): string {
    const copy = (key: string) => (translate ? translate(key) : key);
    if (!Array.isArray(list) || !list.length)
        return copy('Include at least one locale.');
    const ids = new Set<string>();
    const tags = new Set<string>();
    for (const c of list) {
        const issue = localeIssue(c);
        if (issue) return copy(issue);
        const tag = Intl.getCanonicalLocales(c.tag)[0];
        if (ids.has(c.id) || tags.has(tag))
            return copy('Use different language tags for each locale.');
        ids.add(c.id);
        tags.add(tag);
    }
    if (!list.some((c) => c.enabled))
        return copy('Keep at least one language visible to visitors.');
    if (!ids.has(defaultLocaleId))
        return copy('Keep the site’s default language in the list.');
    for (const c of list) {
        if (c.id === defaultLocaleId && c.fallback !== '')
            return copy(
                'The default language cannot fall back to another one.',
            );
        if (c.id !== defaultLocaleId && (!c.fallback || !ids.has(c.fallback)))
            return translate
                ? translate(
                      ':language needs a content fallback from this list.',
                      { language: c.label },
                  )
                : `${c.label} needs a content fallback from this list.`;
    }
    return '';
}
