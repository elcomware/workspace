import { router, usePage } from '@inertiajs/react';
import '@Modules/Publishing/resources/css/locales.css';
import {
    ArrowUpRight,
    Check,
    ChevronRight,
    CircleAlert,
    Clock3,
    Coins,
    Globe2,
    Hash,
    Languages,
    Plus,
    Save,
    Search,
    Text,
    Undo2,
    Upload,
    X,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';
import type { Props } from '../../types';
import {
    listIssue,
    localeFormats,
    localeIssue,
    phraseKey,
    regionalDefaults,
    type LocaleConfig,
} from './locale-config';

type LocaleBuilderProp = {
    siteId: number | null;
    defaultLocaleId: string;
    draft: LocaleConfig[];
    published: LocaleConfig[];
    phrases: string[];
    publicBase: string;
    canPublish: boolean;
};

const tabs = [
    ['Language', Globe2],
    ['Numbers', Hash],
    ['Currency', Coins],
    ['Calendar', Clock3],
    ['Translations', Languages],
] as const;

const days = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];

const decimalSeparators = [
    ['', 'Use locale'],
    ['.', 'Dot (.)'],
    [',', 'Comma (,)'],
    ['٫', 'Arabic decimal (٫)'],
] as const;

const groupSeparators = [
    ...decimalSeparators.slice(0, 3),
    ['\u00a0', 'Space'],
    ['\u202f', 'Narrow space'],
    ['’', 'Apostrophe (’)'],
    ['٬', 'Arabic grouping (٬)'],
] as const;

const numeralLabels: Record<string, string> = {
    latn: 'Western',
    arab: 'Arabic–Indic',
    arabext: 'Eastern Arabic–Indic',
    deva: 'Devanagari',
    beng: 'Bengali',
    thai: 'Thai',
};

const currencies = Intl.supportedValuesOf('currency');
const zones = [
    ...new Set(['UTC', 'Africa/Lome', ...Intl.supportedValuesOf('timeZone')]),
];
const calendars = Intl.supportedValuesOf('calendar');
const numerals = Intl.supportedValuesOf('numberingSystem');
const same = (a: unknown, b: unknown) =>
    JSON.stringify(a) === JSON.stringify(b);
const names = (v: string[]) => v.map((x) => [x, x]);
type Change = (values: Partial<LocaleConfig>) => void;

function normaliseDictionary(raw: unknown): Record<string, string> {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return {};
    return raw as Record<string, string>;
}

function normaliseList(items: LocaleConfig[]): LocaleConfig[] {
    return items.map((item) => ({
        ...item,
        dictionary: normaliseDictionary(item.dictionary),
    }));
}

function Field({
    label,
    children,
    wide = false,
}: {
    label: string;
    children: ReactNode;
    wide?: boolean;
}) {
    return (
        <label className={wide ? 'lc-wide' : ''}>
            <span>{label}</span>
            {children}
        </label>
    );
}

function Choice({
    label,
    value,
    options,
    onSelect,
    wide = false,
}: {
    label: string;
    value: string;
    options: string[][];
    onSelect: (v: string) => void;
    wide?: boolean;
}) {
    return (
        <Field label={label} wide={wide}>
            <select
                value={value}
                onChange={(e) => onSelect(e.target.value)}
                aria-label={label}
            >
                {options.map(([k, v]) => (
                    <option key={k} value={k}>
                        {v}
                    </option>
                ))}
            </select>
        </Field>
    );
}

function Digits({
    label,
    value,
    change,
}: {
    label: string;
    value: number;
    change: (n: number) => void;
}) {
    return (
        <Choice
            label={label}
            options={names(Array.from({ length: 9 }, (_, i) => String(i)))}
            value={String(value)}
            onSelect={(v) => change(+v)}
        />
    );
}

function Translations({
    phrases,
    c,
    patch,
}: {
    phrases: string[];
    c: LocaleConfig;
    patch: Change;
}) {
    const { t, tc } = useT();
    const [q, query] = useState('');
    const [page, move] = useState(0);
    const [source, setSource] = useState('');
    const [value, setValue] = useState('');
    const translate = (s: string) =>
        Object.hasOwn(c.dictionary, s) ? c.dictionary[s] : '';
    const all = [...new Set([...phrases, ...Object.keys(c.dictionary)])];
    const matches = all.filter((key) =>
        (key + ' ' + translate(key))
            .toLowerCase()
            .includes(q.trim().toLowerCase()),
    );
    const size = 6;
    const index = Math.max(
        0,
        Math.min(page, Math.max(0, Math.ceil(matches.length / size) - 1)),
    );
    const set = (key: string, v: string) => {
        const dictionary = { ...c.dictionary, [key]: v };
        if (!v) delete dictionary[key];
        patch({ dictionary });
    };
    function add(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const key = phraseKey(source);
        if (!key || !value.trim()) return;
        set(key, value.trim());
        query(key);
        move(0);
        setSource('');
        setValue('');
    }
    return (
        <div className="lc-trans">
            <details className="lc-new-phrase">
                <summary>
                    <Plus size={16} /> {t('Add a phrase')}
                </summary>
                <form onSubmit={add} className="lc-form">
                    <Field label={t('Original phrase')}>
                        <textarea
                            value={source}
                            onChange={(e) => setSource(e.target.value)}
                            required
                            maxLength={6000}
                        />
                    </Field>
                    <Field label={t('Local wording')}>
                        <textarea
                            dir={c.dir}
                            value={value}
                            onChange={(e) => setValue(e.target.value)}
                            required
                            maxLength={6000}
                        />
                    </Field>
                    <button
                        type="submit"
                        className="lc-outline"
                        disabled={!source.trim() || !value.trim()}
                    >
                        {' '}
                        {t('Apply phrase')}
                    </button>
                </form>
            </details>
            <div className="lc-search">
                <Search size={16} />
                <input
                    aria-label={t('Search phrases')}
                    type="search"
                    placeholder={t('Search site phrases')}
                    value={q}
                    onChange={(e) => {
                        query(e.target.value);
                        move(0);
                    }}
                />
            </div>
            <div className="lc-listmeta">
                <span>
                    {tc(':count phrase|:count phrases', matches.length)}
                </span>
                <span>
                    {tc(
                        ':count custom translation|:count custom translations',
                        Object.keys(c.dictionary).length,
                    )}
                </span>
            </div>
            {matches.slice(index * size, index * size + size).map((key) => (
                <div className="lc-phrase" key={key}>
                    <label>
                        <span>{key}</span>
                        <textarea
                            dir={c.dir}
                            value={translate(key)}
                            placeholder={c.label}
                            rows={key.length > 100 ? 4 : 2}
                            maxLength={6000}
                            onChange={(e) => set(key, e.target.value)}
                        />
                    </label>
                    {Object.hasOwn(c.dictionary, key) && (
                        <button type="button" onClick={() => set(key, '')}>
                            <Undo2 size={14} /> {t('Restore original')}
                        </button>
                    )}
                </div>
            ))}
            {!matches.length && (
                <p>
                    {' '}
                    {t(
                        'No phrases found. Use Add a phrase to supply the exact text.',
                    )}
                </p>
            )}
            {matches.length > size && (
                <div className="lc-controls">
                    <button
                        type="button"
                        className="lc-outline"
                        disabled={index === 0}
                        onClick={() => move(index - 1)}
                    >
                        {' '}
                        {t('Previous')}
                    </button>
                    <span>
                        {t(':page / :total', {
                            page: index + 1,
                            total: Math.ceil(matches.length / size),
                        })}
                    </span>
                    <button
                        type="button"
                        className="lc-outline"
                        disabled={(index + 1) * size >= matches.length}
                        onClick={() => move(index + 1)}
                    >
                        {' '}
                        {t('Next')}
                    </button>
                </div>
            )}
        </div>
    );
}

function Preview({
    c,
    published,
    publicBase,
}: {
    c: LocaleConfig;
    published?: LocaleConfig;
    publicBase: string;
}) {
    const { t } = useT();
    const error = localeIssue(c);
    const sample = !error ? localeFormats(c) : null;
    const today = '2026-12-16T13:30:00Z';
    return (
        <aside className="lc-preview">
            <div className="lc-card">
                <div className="lc-cardtop">
                    <h2>
                        <Text size={17} /> {t('Live preview')}
                    </h2>
                    <span>{c.dir.toUpperCase()}</span>
                </div>
                {sample ? (
                    <div className="lc-sample">
                        <p> {t('Example estimate')}</p>
                        <strong dir={c.dir} lang={c.tag}>
                            {sample.money(850000)}
                        </strong>
                        <dl>
                            {[
                                ['Sample number', sample.number(1234567.891)],
                                ['Percentage', sample.percent(0.37256)],
                                ['Date', sample.date(today)],
                                ['Time', sample.time(today)],
                            ].map(([name, value]) => (
                                <div key={name}>
                                    <dt>{t(name)}</dt>
                                    <dd dir={c.dir} lang={c.tag}>
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <p> {t('Week order')}</p>
                        <div className="lc-week" dir={c.dir} lang={c.tag}>
                            {sample.week.map((d, i) => (
                                <span key={i}>{d}</span>
                            ))}
                        </div>
                        <div className="lc-code" dir={c.dir} lang={c.tag}>
                            {c.label}
                        </div>
                    </div>
                ) : (
                    <p className="lc-problem">
                        <CircleAlert size={16} />
                        {t(error)}
                    </p>
                )}
            </div>
            {published?.enabled ? (
                <a
                    className="lc-open"
                    href={`${publicBase}/${published.tag}/`}
                    target="_blank"
                    rel="noreferrer"
                >
                    {' '}
                    {t('View published site')} <ArrowUpRight size={16} />
                </a>
            ) : (
                <p>
                    {' '}
                    {t(
                        'The language link appears once this locale is enabled and published.',
                    )}
                </p>
            )}
        </aside>
    );
}

function Settings({
    list,
    defaultLocaleId,
    phrases,
    c,
    patch,
    tab,
}: {
    list: LocaleConfig[];
    defaultLocaleId: string;
    phrases: string[];
    c: LocaleConfig;
    patch: Change;
    tab: number;
}) {
    const { t, locale } = useT();
    const currencyNames = new Intl.DisplayNames([locale], { type: 'currency' });
    const calendarNames = new Intl.DisplayNames([locale], { type: 'calendar' });
    const localizeOptions = (options: readonly (readonly [string, string])[]) =>
        options.map(([code, label]) => [code, t(label)]);
    if (tab === 4)
        return (
            <Translations key={c.id} phrases={phrases} c={c} patch={patch} />
        );
    if (tab === 3)
        return (
            <div className="lc-form">
                <Choice
                    label={t('Calendar system')}
                    options={calendars.map((key) => [
                        key,
                        calendarNames.of(key) ?? key,
                    ])}
                    value={c.calendar}
                    onSelect={(calendar) => patch({ calendar })}
                />
                <Choice
                    label={t('Date format')}
                    options={localizeOptions([
                        ['short', 'Short'],
                        ['medium', 'Medium'],
                        ['long', 'Long'],
                        ['full', 'Full'],
                    ])}
                    value={c.dateStyle}
                    onSelect={(dateStyle) =>
                        patch({
                            dateStyle: dateStyle as LocaleConfig['dateStyle'],
                        })
                    }
                />
                <Choice
                    label={t('First day of week')}
                    options={days.map((d, i) => [String(i + 1), t(d)])}
                    value={String(c.firstDay)}
                    onSelect={(v) => patch({ firstDay: +v })}
                />
                <Choice
                    label={t('Time format')}
                    options={localizeOptions([
                        ['h12', '12 hours'],
                        ['h23', '24 hours'],
                    ])}
                    value={c.hourCycle}
                    onSelect={(hourCycle) =>
                        patch({
                            hourCycle: hourCycle as LocaleConfig['hourCycle'],
                        })
                    }
                />
                <Choice
                    label={t('Time zone')}
                    options={names(zones)}
                    value={c.zone}
                    onSelect={(zone) => patch({ zone })}
                    wide
                />
            </div>
        );
    if (tab === 2)
        return (
            <div className="lc-form">
                <Choice
                    label={t('Display currency')}
                    wide
                    options={currencies.map((key) => [
                        key,
                        key + ' · ' + currencyNames.of(key),
                    ])}
                    value={c.currency}
                    onSelect={(currency) =>
                        patch({
                            currency,
                            currencyDigits:
                                new Intl.NumberFormat('en', {
                                    style: 'currency',
                                    currency,
                                }).resolvedOptions().minimumFractionDigits ?? 0,
                            rate: currency === 'XOF' ? 1 : 0,
                        })
                    }
                />
                <Choice
                    label={t('Currency label')}
                    value={c.currencyDisplay}
                    options={localizeOptions([
                        ['symbol', 'Symbol'],
                        ['narrowSymbol', 'Short symbol'],
                        ['code', 'Currency code'],
                        ['name', 'Full name'],
                    ])}
                    onSelect={(value) =>
                        patch({
                            currencyDisplay:
                                value as LocaleConfig['currencyDisplay'],
                        })
                    }
                />
                <Digits
                    label={t('Currency decimals')}
                    value={c.currencyDigits}
                    change={(currencyDigits) => patch({ currencyDigits })}
                />
                <Field
                    wide
                    label={t(':currency per 1 XOF', { currency: c.currency })}
                >
                    <input
                        key={c.currency}
                        type="number"
                        step="any"
                        min="0"
                        disabled={c.currency === 'XOF'}
                        defaultValue={c.rate || ''}
                        placeholder={t('Enter a rate')}
                        onChange={(e) =>
                            patch({ rate: Number(e.target.value) })
                        }
                    />
                </Field>
                <p className="lc-wide">
                    {' '}
                    {t('Check the exchange rate manually before publishing.')}
                </p>
            </div>
        );
    if (tab === 1)
        return (
            <div className="lc-form">
                <Choice
                    label={t('Numerals')}
                    options={numerals.map((code) => [
                        code,
                        (numeralLabels[code] ? t(numeralLabels[code]) : code) +
                            ' · ' +
                            new Intl.NumberFormat('en', {
                                numberingSystem: code,
                            }).format(123),
                    ])}
                    value={c.numbering}
                    onSelect={(numbering) => patch({ numbering })}
                />
                <Choice
                    label={t('Digit grouping')}
                    options={localizeOptions([
                        ['yes', 'Grouping enabled'],
                        ['no', 'Grouping disabled'],
                    ])}
                    value={c.grouping ? 'yes' : 'no'}
                    onSelect={(v) => patch({ grouping: v === 'yes' })}
                />
                <Choice
                    label={t('Decimal separator')}
                    options={localizeOptions(decimalSeparators)}
                    value={c.decimal}
                    onSelect={(decimal) => patch({ decimal })}
                />
                <Choice
                    label={t('Grouping separator')}
                    options={localizeOptions(groupSeparators)}
                    value={c.group}
                    onSelect={(group) => patch({ group })}
                />
                <Digits
                    label={t('Minimum fraction digits')}
                    value={c.minimum}
                    change={(minimum) => patch({ minimum })}
                />
                <Digits
                    label={t('Maximum fraction digits')}
                    value={c.maximum}
                    change={(maximum) => patch({ maximum })}
                />
                <Digits
                    label={t('Percentage decimals')}
                    value={c.percent}
                    change={(percent) => patch({ percent })}
                />
            </div>
        );

    const isDefault = c.id === defaultLocaleId;
    const shortSlug = c.tag.split('-')[0].toLowerCase();
    return (
        <div className="lc-form">
            <Field label={t('Display name')}>
                <input
                    value={c.label}
                    dir="auto"
                    maxLength={60}
                    onChange={(e) => patch({ label: e.target.value })}
                />
            </Field>
            <Field label={t('Language tag')}>
                <input
                    value={c.tag}
                    maxLength={50}
                    placeholder="fr-TG"
                    onChange={(e) => patch({ tag: e.target.value })}
                />
            </Field>
            <Choice
                label={t('Text direction')}
                options={localizeOptions([
                    ['ltr', 'Left to right'],
                    ['rtl', 'Right to left'],
                ])}
                value={c.dir}
                onSelect={(dir) =>
                    patch({ dir: dir === 'rtl' ? 'rtl' : 'ltr' })
                }
            />
            <Field label={t('Content fallback')}>
                <select
                    disabled={isDefault}
                    value={c.fallback}
                    onChange={(e) => patch({ fallback: e.target.value })}
                >
                    {isDefault && <option value="">{c.label || c.tag}</option>}
                    {list
                        .filter((other) => other.id !== c.id)
                        .map((other) => (
                            <option key={other.id} value={other.id}>
                                {other.label || other.tag}
                            </option>
                        ))}
                </select>
            </Field>
            <label className="lc-wide lc-visibility">
                <input
                    type="checkbox"
                    checked={c.enabled}
                    onChange={(e) => patch({ enabled: e.target.checked })}
                />
                <span> {t('Show in language menu')}</span>
            </label>
            <code className="lc-wide">/{shortSlug}/</code>
        </div>
    );
}

/** Port of prototype office/Locales.tsx wired to LocaleBuilderController. */
export function LocalesScreen({ organization }: Props) {
    const { t } = useT();
    const page = usePage<{ localeBuilder: LocaleBuilderProp }>();
    const data = page.props.localeBuilder;

    if (!data.siteId || data.draft.length === 0) {
        return (
            <div className="lc">
                <section className="lc-card">
                    <p> {t('No locales configured for this site yet.')}</p>
                </section>
            </div>
        );
    }

    return (
        <LocaleEditor
            key={data.siteId}
            base={`/work/${organization.slug}/publishing`}
            data={data}
            siteId={data.siteId}
            saved={normaliseList(data.draft)}
            published={normaliseList(data.published)}
        />
    );
}

function LocaleEditor({
    base,
    data,
    siteId,
    saved,
    published,
}: {
    base: string;
    data: LocaleBuilderProp;
    siteId: number;
    saved: LocaleConfig[];
    published: LocaleConfig[];
}) {
    const { t, tc } = useT();
    const [version, setVersion] = useState(saved);
    const [list, setList] = useState(saved);
    const [current, select] = useState(list[0].id);
    const [tab, switchTab] = useState(0);
    const [adding, show] = useState(false);
    const [code, setCode] = useState('');
    const [feedback, warn] = useState('');
    const [busy, setBusy] = useState(false);

    const c = list.find((l) => l.id === current) ?? list[0];
    const changed = !same(list, saved);
    const live = same(list, published);
    const stale = !same(saved, version);
    const issue = listIssue(list, data.defaultLocaleId, t);
    const invalid = list.find((l) => localeIssue(l));
    const patch: Change = (edit) =>
        setList(list.map((l) => (l.id === c.id ? { ...l, ...edit } : l)));

    function save(publish: boolean) {
        if (busy || stale || issue) return;
        setBusy(true);
        const endpoint = publish
            ? `${base}/locale-builder/publish`
            : `${base}/locale-builder/draft`;
        router.post(
            endpoint,
            {
                site_id: siteId,
                locales: list.map((l) => ({
                    id: l.id,
                    tag: l.tag,
                    label: l.label,
                    fallback: l.fallback,
                    enabled: l.enabled,
                    dir: l.dir,
                    numbering: l.numbering,
                    grouping: l.grouping,
                    decimal: l.decimal,
                    group: l.group,
                    minimum: l.minimum,
                    maximum: l.maximum,
                    percent: l.percent,
                    currency: l.currency,
                    currencyDisplay: l.currencyDisplay,
                    rate: l.rate,
                    currencyDigits: l.currencyDigits,
                    dateStyle: l.dateStyle,
                    hourCycle: l.hourCycle,
                    calendar: l.calendar,
                    zone: l.zone,
                    firstDay: l.firstDay,
                    dictionary: { ...l.dictionary },
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVersion(list);
                    setBusy(false);
                    warn('');
                },
                onError: (errors) => {
                    setBusy(false);
                    warn(
                        Object.values(errors)[0] ??
                            t(
                                'Could not save locales. Please check your entries.',
                            ),
                    );
                },
            },
        );
    }

    function add(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        try {
            const next = regionalDefaults(code, data.defaultLocaleId);
            if (
                list.some(
                    (l) =>
                        l.id === next.id ||
                        l.tag.toLowerCase() === next.tag.toLowerCase(),
                )
            ) {
                warn(
                    t(
                        'This language is already listed. Add a region for another variant.',
                    ),
                );
                return;
            }
            const problem = localeIssue(next);
            if (problem) {
                warn(t(problem));
                return;
            }
            setList([...list, next]);
            select(next.id);
            switchTab(0);
            show(false);
            setCode('');
            warn('');
        } catch {
            warn(t('Use a valid language tag such as pt-BR or es-MX.'));
        }
    }

    return (
        <div className="lc">
            <div className="lc-tools">
                <div>
                    <span className="lc-state">
                        {tc(
                            ':count live language|:count live languages',
                            published.filter((l) => l.enabled).length,
                        )}
                    </span>
                    <span>
                        {changed
                            ? t('Unsaved changes')
                            : live
                              ? t('Published')
                              : t('Draft saved')}
                    </span>
                </div>
                <div>
                    <button
                        type="button"
                        className="lc-outline"
                        aria-expanded={adding}
                        onClick={() => {
                            show(!adding);
                            warn('');
                        }}
                    >
                        <Plus size={16} /> {t('Add locale')}
                    </button>
                    <button
                        type="button"
                        className="lc-outline"
                        disabled={!changed || !!issue || busy || stale}
                        onClick={() => save(false)}
                    >
                        <Save size={16} /> {t('Save draft')}
                    </button>
                    <button
                        type="button"
                        className="ws-action"
                        disabled={
                            (live && !changed) ||
                            !!issue ||
                            busy ||
                            stale ||
                            !data.canPublish
                        }
                        onClick={() => save(true)}
                    >
                        <Upload size={16} /> {t('Publish locales')}
                    </button>
                </div>
            </div>
            {adding && (
                <form className="lc-add" onSubmit={add}>
                    <Field label={t('New language tag')}>
                        <input
                            autoFocus
                            value={code}
                            placeholder="pt-BR"
                            required
                            maxLength={50}
                            onChange={(e) => {
                                setCode(e.target.value);
                                warn('');
                            }}
                        />
                    </Field>
                    <p>
                        {' '}
                        {t(
                            'Use a language and optional region, such as es-MX, pt-BR or en-US. You can customise the defaults before publishing.',
                        )}
                    </p>
                    <button type="submit" className="ws-action">
                        {' '}
                        {t('Create locale')}
                    </button>
                    <button
                        className="lc-outline"
                        type="button"
                        aria-label={t('Cancel new locale')}
                        onClick={() => show(false)}
                    >
                        <X size={16} />
                    </button>
                    {feedback && (
                        <p className="lc-problem lc-wide" role="alert">
                            {feedback}
                        </p>
                    )}
                </form>
            )}
            {stale && (
                <p className="lc-problem" role="alert">
                    {t('Another session saved a locale draft.')}{' '}
                    <button
                        type="button"
                        onClick={() => {
                            setList(saved);
                            setVersion(saved);
                            select(saved[0].id);
                        }}
                    >
                        {' '}
                        {t('Load saved languages and discard local edits')}
                    </button>
                </p>
            )}
            {issue && (
                <p className="lc-problem" role="alert">
                    <CircleAlert size={16} />
                    {invalid?.label} {issue}
                </p>
            )}
            {feedback && !adding && (
                <p className="lc-problem" role="alert">
                    <CircleAlert size={16} />
                    {feedback}
                </p>
            )}
            <div className="lc-grid">
                <aside className="lc-langs lc-card">
                    <div className="lc-cardtop">
                        <h2> {t('Languages')}</h2>
                        <span>{list.length}</span>
                    </div>
                    <div
                        className="lc-rows"
                        role="group"
                        aria-label={t('Languages')}
                    >
                        {list.map((l) => (
                            <button
                                key={l.id}
                                type="button"
                                aria-pressed={c.id === l.id}
                                onClick={() => {
                                    select(l.id);
                                    switchTab(0);
                                }}
                            >
                                <span>
                                    <strong dir="auto">
                                        {l.label || l.id}
                                    </strong>
                                    <small>
                                        {l.tag} ·{' '}
                                        {!l.enabled
                                            ? t('Hidden')
                                            : published.some((p) => same(p, l))
                                              ? t('Live')
                                              : t('Draft')}
                                    </small>
                                </span>
                                {l.id === c.id ? (
                                    <Check size={16} />
                                ) : (
                                    <ChevronRight size={15} />
                                )}
                            </button>
                        ))}
                    </div>
                </aside>
                <section className="lc-card lc-fields">
                    <div className="lc-options">
                        <div className="lc-cardtop">
                            <h2>
                                <Globe2 size={17} />
                                <bdi>{c.label || c.id}</bdi>
                            </h2>
                            <span>
                                {c.tag}{' '}
                                <HelpTip
                                    label={t(':setting settings', {
                                        setting: t(tabs[tab][0]),
                                    })}
                                    ariaLabel={t(
                                        'Help with :setting settings',
                                        { setting: t(tabs[tab][0]) },
                                    )}
                                >
                                    {t(
                                        [
                                            'The language tag sets regional formatting. Use Translations to customise wording. Your link stays the same when you update regional preferences.',
                                            'Separators apply to numbers, percentages and currency. Set the number of decimal places for each format independently.',
                                            'Calculations use West African CFA francs (XOF). Other currencies show an estimate alongside the original amount.',
                                            'Changing the time zone affects timestamps. Delivery dates stay on the same calendar day.',
                                            'Use the exact wording from the website. Changes apply wherever that phrase occurs. Untranslated text uses the fallback language.',
                                        ][tab],
                                    )}
                                </HelpTip>
                            </span>
                        </div>
                    </div>
                    <div className="ew-tab-frame lc-settings-frame">
                        <TabList
                            id="locale-settings"
                            label={t('Locale settings')}
                            className="lc-settings-tabs"
                            attached
                            items={tabs.map(([name, Icon], i) => ({
                                id: String(i),
                                label: t(name),
                                icon: Icon,
                                panelId: 'locale-settings-panel',
                            }))}
                            value={String(tab)}
                            onChange={(next) => switchTab(Number(next))}
                        />
                        <div
                            className="ew-tab-panel lc-settings-panel"
                            id="locale-settings-panel"
                            role="tabpanel"
                            aria-labelledby={'locale-settings-tab-' + tab}
                        >
                            <Settings
                                key={c.id}
                                list={list}
                                defaultLocaleId={data.defaultLocaleId}
                                phrases={data.phrases}
                                c={c}
                                tab={tab}
                                patch={patch}
                            />
                        </div>
                    </div>
                </section>
                <Preview
                    c={c}
                    published={published.find((l) => l.id === c.id)}
                    publicBase={data.publicBase}
                />
            </div>
        </div>
    );
}
