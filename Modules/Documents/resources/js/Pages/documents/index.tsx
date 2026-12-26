import { useT, type Translate } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { MediaField } from '@/components/design-system/MediaPicker';
import { Head, router, usePage } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import {
    BookOpen,
    BriefcaseBusiness,
    Check,
    ContactRound,
    ClipboardList,
    ReceiptText,
    Copy,
    Download,
    FileCheck2,
    FilePenLine,
    FileText,
    Eye,
    PenLine,
    Settings2,
    History,
    LibraryBig,
    Mail,
    Palette,
    Plus,
    Printer,
    Save,
    ShieldCheck,
    Stamp,
    Undo2,
} from 'lucide-react';
import {
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type CSSProperties,
    type ReactNode,
} from 'react';
import { createPortal } from 'react-dom';
import { DataTable } from '@/components/design-system/DataTable';
import { DateField } from '@/components/design-system/DateField';
import { TabList } from '@/components/design-system/TabList';
import { HelpTip } from '@/components/design-system/HelpTip';
import { PreviewFrame } from '@/components/design-system/PreviewFrame';
import { SplitPane } from '@/components/design-system/SplitPane';
import { RichEditor, RichText } from '@/components/design-system/RichEditor';
import { escaped, plainBody } from '@/components/design-system/documentMarkup';
import {
    formats,
    formatPresentation,
    legacyStationery,
    markURL,
    officialLogoCrop,
    officialWordmark,
    separateOrganisationName,
    standardBrands,
    starterContent,
    starters,
    usesOfficialLockup,
    type Brand,
    type DocumentRecord,
    type Draft,
    type Incoming,
    type MergeGroup,
    type StudioContact,
    type Template,
} from '../../Components/document-brand';
import {
    dateLabel,
    exportDraft,
    plainText,
} from '../../Components/document-export';
import { actionIcons } from '@/components/design-system/actionIcons';
import {
    canRestoreDraft,
    clearParkedDraft,
    parkedDraft,
    parkDraft,
} from '../../Components/draft-history';

type Props = {
    organization: { id: number; name: string; slug: string };
    me: { id: number; name: string; role: string };
    contact: StudioContact;
    brands: Brand[];
    templates: Template[];
    records: DocumentRecord[];
    mergeGroups: MergeGroup[];
    brandOperations: { create: boolean; update: boolean };
    templateOperations: { create: boolean; update: boolean };
    entryOperations: {
        create: boolean;
        update: boolean;
        review: boolean;
        finalize: boolean;
        archive: boolean;
        export: boolean;
    };
    canViewBrands: boolean;
    canViewTemplates: boolean;
    incoming: Incoming | null;
};

const latest = (r: DocumentRecord) => r.revisions[0];
const short = (s: string) => s.slice(0, 255);
const today = () => new Date().toISOString().slice(0, 10);
const stamp = () =>
    'EW-' +
    today().replaceAll('-', '') +
    '-' +
    (
        crypto.randomUUID?.().slice(0, 4) ??
        Math.random().toString(36).slice(2, 6)
    ).toUpperCase();
const tabs = ['Compose', 'Library', 'Letterheads', 'Templates'] as const;
const formatLabel = (translate: Translate, kind: string) =>
    formats.some((format) => format === kind) ? translate(kind) : kind;
const templateName = (translate: Translate, template: Template) =>
    starters.some(
        (starter) =>
            starter.id === template.id && starter.name === template.name,
    )
        ? translate(template.name)
        : template.name;
const tabIcons = [FilePenLine, LibraryBig, Palette, Stamp];
const hasGap = (s: string) => /\{\{\w+\}\}|\[[^\]]{1,110}\]/.test(s);

function templateIcon(kind: string) {
    const Icon =
        kind === 'Email'
            ? Mail
            : kind === 'Publication'
              ? BookOpen
              : kind === 'Contract'
                ? FileCheck2
                : kind === 'Proposal'
                  ? BriefcaseBusiness
                  : kind === 'Report'
                    ? ClipboardList
                    : kind === 'Payslip'
                      ? ReceiptText
                      : kind === 'Offer letter'
                        ? ContactRound
                        : FileText;
    return <Icon size={19} aria-hidden="true" />;
}

function brandingReady(brand: Brand) {
    return !!brand.organisation.trim() && !!brand.name.trim();
}

function readSessionHandoff(): Incoming | undefined {
    try {
        if (!new URLSearchParams(window.location.search).has('handoff'))
            return undefined;
        const raw = sessionStorage.getItem('ew-document-handoff');
        sessionStorage.removeItem('ew-document-handoff');
        if (!raw) return undefined;
        const parsed = JSON.parse(raw) as Partial<Incoming>;
        if (!parsed || typeof parsed !== 'object') return undefined;
        return {
            kind: formats.includes(parsed.kind as (typeof formats)[number])
                ? (parsed.kind as (typeof formats)[number])
                : 'Letter',
            title:
                typeof parsed.title === 'string'
                    ? parsed.title.slice(0, 255)
                    : '',
            body:
                typeof parsed.body === 'string'
                    ? parsed.body.slice(0, 24000)
                    : '',
            recipient:
                typeof parsed.recipient === 'string'
                    ? parsed.recipient.slice(0, 500)
                    : '',
            email:
                typeof parsed.email === 'string'
                    ? parsed.email.slice(0, 255)
                    : '',
            reference:
                typeof parsed.reference === 'string'
                    ? parsed.reference.slice(0, 255)
                    : undefined,
        };
    } catch {
        return undefined;
    }
}

const SHEET = 1123; // one A4 sheet at 96 dpi

/** One A4 sheet. A long sheet gets a dashed guide at every page boundary. */
function Sheet({
    guides,
    first,
    total,
    onHeight,
    className,
    format,
    style,
    children,
}: {
    guides: boolean;
    first: number;
    total: number;
    onHeight: (height: number) => void;
    className: string;
    format: string;
    style: CSSProperties;
    children: ReactNode;
}) {
    const { t } = useT();
    const node = useRef<HTMLElement>(null);
    const [pages, setPages] = useState(1);
    useLayoutEffect(() => {
        const el = node.current;
        if (!el || !guides) return;
        const measure = () => {
            const h = el.offsetHeight;
            setPages(Math.max(1, Math.ceil((h - 4) / SHEET)));
            onHeight(h);
        };
        const observer = new ResizeObserver(measure);
        observer.observe(el);
        measure();
        return () => observer.disconnect();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [guides]);
    return (
        <article
            className={className}
            data-format={format}
            style={style}
            aria-label={t('Document sheet')}
            ref={node}
        >
            {children}
            {guides &&
                Array.from({ length: pages - 1 }, (_, i) => (
                    <span
                        key={i}
                        className="ds-guide"
                        aria-hidden="true"
                        style={{ top: (i + 1) * SHEET }}
                    >
                        <b>
                            {t('Page :number begins', {
                                number: first + i + 2,
                            })}
                        </b>
                    </span>
                ))}
            {guides && total > 1 && (
                <span className="ds-sheet-tag" aria-hidden="true">
                    {t('Page :page of :total', {
                        page:
                            String(first + 1) +
                            (pages > 1 ? '–' + (first + pages) : ''),
                        total,
                    })}
                </span>
            )}
        </article>
    );
}

function StudioFooter({
    brand,
    className = '',
    measure,
}: {
    brand: Brand;
    className?: string;
    measure?: (node: HTMLElement | null) => void;
}) {
    if (!brand.footer && !brand.contact) return null;

    return (
        <footer className={`ds-footer ${className}`} ref={measure}>
            {brand.footer && <b dir="auto">{brand.footer}</b>}
            {brand.contact && <span dir="auto">{brand.contact}</span>}
        </footer>
    );
}

// Encode custom stationery text as a CSS string, never as raw stylesheet source.
const printFooterText = (value: string) =>
    '"' +
    Array.from(
        value,
        (character) => '\\' + character.codePointAt(0)?.toString(16) + ' ',
    ).join('') +
    '"';
const printColour = (value: string, fallback: string) =>
    /^#[a-f0-9]{6}$/i.test(value) ? value : fallback;

// Chrome's generated margin content doesn't honor overflow-wrap on every
// long token. Add invisible break opportunities without truncating the text.
const printableFooterLine = (value: string) =>
    value
        .replace(/\s+/gu, ' ')
        .trim()
        .replace(/\S{36}(?=\S)/gu, '$&\u200b');

// Older print engines discard nested page-margin boxes. Preserve the
// previous in-flow footer there so custom stationery never vanishes.
function supportsNativePageFooter(): boolean {
    try {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(
            '@page { @bottom-center { content: "studio-footer-probe"; } }',
        );
        const rule = sheet.cssRules[0] as CSSPageRule | undefined;
        return Boolean(
            rule?.cssRules?.length &&
            rule.cssRules[0]?.cssText.includes('@bottom-center'),
        );
    } catch {
        return false;
    }
}

function PrintedStudioPaper({ draft }: { draft: Draft }) {
    const { brand } = draft;
    const footerText = printableFooterLine(brand.footer);
    const contactText = printableFooterLine(brand.contact);
    const footer = useRef<HTMLElement | null>(null);
    const [footerHeight, setFooterHeight] = useState(0);
    const [nativeFooter, setNativeFooter] = useState(false);
    useLayoutEffect(() => setNativeFooter(supportsNativePageFooter()), []);
    const hasFooter = !!(footerText || contactText);

    useLayoutEffect(() => {
        const node = footer.current;
        if (!hasFooter || !node) return;

        const measure = () => {
            // Rounded up so fractional line boxes are fully reserved in print.
            const height = Math.ceil(node.getBoundingClientRect().height);
            if (height > 0) setFooterHeight(height);
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(node);
        return () => observer.disconnect();
    }, [hasFooter, footerText, contactText]);

    const reserved = nativeFooter && hasFooter ? footerHeight : 0;
    const text = [footerText, contactText].filter(Boolean).join('\n');
    const ink = printColour(brand.ink, '#202932');
    const accent = printColour(brand.accent, '#D4A853');
    // Native page-margin boxes are positioned independently of body flow and
    // repeat on physical pages, including pages added by a manual break.
    const footerRule =
        nativeFooter && text
            ? `@bottom-center {
            content: ${printFooterText(text)};
            width: 174mm;
            min-width: 174mm;
            padding: 0 0 11mm;
            vertical-align: bottom;
            text-align: start;
            white-space: pre-line;
            overflow-wrap: anywhere;
            font: 8.58pt/1.5 Arial, sans-serif;
            color: ${ink};
            border-top: 1px solid ${accent};
        }`
            : '';
    return (
        <div
            className="ds-print"
            style={{ '--d-ink': ink, '--d-accent': accent } as CSSProperties}
        >
            <style>{`@media print { @page studio {
                margin-bottom: calc(17mm + ${reserved}px);
                ${footerRule}
            } }`}</style>
            <StudioPaper d={draft} printInlineFooter={!nativeFooter} />
            <StudioFooter
                brand={{ ...brand, footer: footerText, contact: contactText }}
                className="ds-print-footer"
                measure={(node) => {
                    footer.current = node;
                }}
            />
        </div>
    );
}

function StudioPaper({
    d,
    guides = false,
    printInlineFooter = false,
    onPages,
}: {
    d: Draft;
    guides?: boolean;
    printInlineFooter?: boolean;
    onPages?: (pages: number) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const b = d.brand;
    const official = usesOfficialLockup(b);
    const organisation = official
        ? separateOrganisationName(b)
        : b.organisation;
    const presentation = formatPresentation(d.kind);
    const sheets = d.body
        .split(
            /(?:^|\r?\n)(?::(?:left|center|right|justify): )?[^\S\r\n]*---[^\S\r\n]*(?=\r?\n|$)/,
        )
        .filter((section) => section.trim());
    if (!sheets.length) sheets.push('');
    const [heights, setHeights] = useState<number[]>([]);
    const counts = sheets.map((_, i) =>
        Math.max(1, Math.ceil(((heights[i] ?? SHEET) - 4) / SHEET)),
    );
    const total = counts.reduce((a, c) => a + c, 0);
    useEffect(() => {
        if (guides) onPages?.(total);
    }, [guides, total, onPages]);

    return (
        <div className="ds-sheets">
            {sheets.map((body, index) => (
                <Sheet
                    guides={guides}
                    first={counts.slice(0, index).reduce((a, c) => a + c, 0)}
                    total={total}
                    onHeight={(h) =>
                        setHeights((prev) =>
                            prev[index] === h
                                ? prev
                                : Object.assign([...prev], { [index]: h }),
                        )
                    }
                    className={'ds-paper ds-' + b.layout}
                    format={presentation.key}
                    style={
                        {
                            '--d-ink': b.ink,
                            '--d-accent': b.accent,
                            '--d-type': b.typeface,
                        } as CSSProperties
                    }
                    key={index}
                >
                    <header className="ds-letterhead">
                        {official ? (
                            <div className="ds-official-identity">
                                <svg
                                    viewBox={[
                                        officialLogoCrop.x,
                                        officialLogoCrop.y,
                                        officialLogoCrop.w,
                                        officialWordmark.lockupHeight,
                                    ].join(' ')}
                                    role="img"
                                    aria-label="Elcomware"
                                    aria-description={b.tagline ?? undefined}
                                >
                                    <image
                                        href={markURL(b, b.layout === 'Band')}
                                        width={officialLogoCrop.width}
                                        height={officialLogoCrop.height}
                                    />
                                    <text
                                        x={officialWordmark.x}
                                        y={officialWordmark.taglineBaseline}
                                        textLength={
                                            officialWordmark.taglineWidth
                                        }
                                        lengthAdjust="spacingAndGlyphs"
                                        fill="currentColor"
                                        fontFamily="Arial, sans-serif"
                                        fontSize={110}
                                        fontWeight={600}
                                    >
                                        {b.tagline}
                                    </text>
                                </svg>
                                {organisation && (
                                    <strong dir="auto">{organisation}</strong>
                                )}
                            </div>
                        ) : (
                            <div>
                                {b.logo && <img alt="" src={markURL(b)} />}
                                <strong dir="auto">{organisation}</strong>
                            </div>
                        )}
                        {b.address && <small dir="auto">{b.address}</small>}
                    </header>
                    <div className="ds-paper-heading">
                        <div className="ds-code">
                            <span className="ds-kind">
                                {formatLabel(t, d.kind)}
                            </span>
                            <div className="ds-paper-meta">
                                {d.reference && (
                                    <span dir="auto">{d.reference}</span>
                                )}
                                {d.date && (
                                    <time dateTime={d.date}>
                                        {dateLabel(formatter, d.date)}
                                    </time>
                                )}
                            </div>
                        </div>
                        {index === 0 && (
                            <>
                                {d.title && <h2 dir="auto">{d.title}</h2>}
                                {d.recipient && (
                                    <div className="ds-recipient" dir="auto">
                                        {d.recipient}
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                    <RichText
                        value={index === 0 ? body : body.replace(/^\r?\n/, '')}
                        className="ds-copy"
                    />
                    {index === sheets.length - 1 &&
                        (d.closing || d.signer || d.role) && (
                            <div className="ds-signature">
                                {d.closing && (
                                    <span dir="auto">{d.closing}</span>
                                )}
                                {d.signer && (
                                    <strong dir="auto">{d.signer}</strong>
                                )}
                                {d.role && <span dir="auto">{d.role}</span>}
                            </div>
                        )}
                    {(guides || printInlineFooter) && (
                        <StudioFooter brand={b} />
                    )}
                </Sheet>
            ))}
        </div>
    );
}

function Paper({
    d,
    tools,
    active = true,
}: {
    d: Draft;
    tools?: ReactNode;
    active?: boolean;
}) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const words = active
        ? plainBody(d.body).trim().split(/\s+/).filter(Boolean).length
        : 0;
    const [pages, setPages] = useState(1);

    return (
        <div className="ds-proof ds-proof-fill">
            {active && (
                <PreviewFrame
                    label={t('Document preview')}
                    storageKey="studio"
                    pageWidth={794}
                    sheetHeight={SHEET}
                    paper
                    toolbar={
                        <div className="ds-output">
                            <div className="ds-label">
                                {templateIcon(d.kind)}
                                <span>
                                    {formatLabel(t, d.kind)} · A4 ·{' '}
                                    {tc(':count page|:count pages', pages)} ·{' '}
                                    {tc(':number word|:number words', words, {
                                        number: formatter.number(words),
                                    })}
                                </span>
                                <HelpTip label={t('About the document proof')}>
                                    {t(
                                        'Check the footer and page breaks in Print / PDF before sharing.',
                                    )}
                                </HelpTip>
                            </div>
                            {tools}
                        </div>
                    }
                >
                    <StudioPaper d={d} guides onPages={setPages} />
                </PreviewFrame>
            )}
            {active &&
                typeof document !== 'undefined' &&
                createPortal(<PrintedStudioPaper draft={d} />, document.body)}
        </div>
    );
}

function BrandChooser({
    rows,
    brand,
    change,
}: {
    rows: Brand[];
    brand: Brand;
    change: (b: Brand) => void;
}) {
    const { t } = useT();
    const old = !rows.some((b) => JSON.stringify(b) === JSON.stringify(brand));
    return (
        <label>
            {t('Letterhead')}
            <select
                value={old ? 'saved' : brand.id}
                onChange={(e) => {
                    const b = rows.find((x) => x.id === e.target.value);
                    if (b) change(b);
                }}
            >
                {old && (
                    <option value="saved">
                        {t('Saved version')} · {brand.name}
                    </option>
                )}
                {rows.map((b) => (
                    <option key={b.id} value={b.id}>
                        {b.name}
                    </option>
                ))}
            </select>
        </label>
    );
}

/** Port of prototype office/DocumentStudio.tsx wired to DocumentsController. */
export default function DocumentsIndex(props: Props) {
    const { t, locale } = useT();
    const formatter = useFormat();
    const {
        url,
        props: { auth },
    } = usePage();
    const {
        organization,
        me,
        contact,
        brands: storedBrands,
        templates: storedTemplates,
        records,
        mergeGroups,
        brandOperations,
        templateOperations,
        entryOperations,
        canViewBrands,
        canViewTemplates,
        incoming: queryIncoming,
    } = props;
    const {
        create: canCreate,
        update: canUpdate,
        review: canReview,
        finalize: canFinalize,
        archive: canArchive,
        export: canExport,
    } = entryOperations;
    const canBrandCreate = canViewBrands && brandOperations.create;
    const canBrandUpdate = canViewBrands && brandOperations.update;
    const canTemplateCreate = canViewTemplates && templateOperations.create;
    const canTemplateUpdate = canViewTemplates && templateOperations.update;
    const canEditRecord = (record: DocumentRecord) =>
        canUpdate &&
        (record.status !== 'Archived' || canArchive) &&
        (record.status !== 'Approved' || canFinalize);
    const base = `/work/${organization.slug}/documents`;
    const authUser = auth.user.id;
    const defaults = useMemo(
        () => standardBrands(contact, locale),
        [contact, locale],
    );
    const brands = useMemo(
        () => [...storedBrands, ...defaults],
        [storedBrands, defaults],
    );
    const templates = useMemo(
        () => [...storedTemplates, ...starters],
        [storedTemplates],
    );

    const defaultBrand = (key: string) =>
        brands.find((b) => b.id === key) ?? brands[0];
    const forTemplate = (t: Template) => {
        const builtin = starters.includes(t);
        const custom = builtin
            ? storedBrands.find((b) => b.uses?.includes(t.kind))
            : undefined;
        const choice = custom ?? defaultBrand(t.brandId);
        return builtin ? choice : legacyStationery(choice);
    };

    const [initialIncoming] = useState<Incoming | undefined>(() =>
        canCreate ? (queryIncoming ?? readSessionHandoff()) : undefined,
    );

    function create(t: Template, input?: Incoming): Draft {
        const kind = input?.kind || t.kind;
        const fallback = starters.find((s) => s.kind === kind) ?? starters[0];
        const sample = starterContent(input ? fallback : t, locale);
        return {
            kind,
            imported: !!input,
            title: input?.title ?? sample.title,
            body: input ? escaped(input.body) : sample.body,
            closing: sample.closing,
            recipient: (input?.recipient ?? '').slice(0, 500),
            email: short(input?.email ?? '').replace(/[\r\n]/g, ''),
            date: today(),
            signer: short(me.name),
            role: short(me.role),
            reference: short(input?.reference || stamp()),
            brand: forTemplate(input ? fallback : t),
        };
    }

    function hydrateDraft(
        raw: DocumentRecord['revisions'][number]['draft'],
    ): Draft {
        const fallbackTemplate =
            starters.find((s) => s.kind === raw.kind) ?? starters[0];
        const fallback = forTemplate(fallbackTemplate);
        return {
            ...raw,
            // Older revisions without a snapshot keep their original fallback
            // letterhead rather than acquiring the new starter cover.
            brand: raw.brand ?? legacyStationery(fallback),
        };
    }

    const [initialDraft] = useState(() => create(starters[0], initialIncoming));
    const [draft, setDraft] = useState(initialDraft);
    const [historyCandidate, setHistoryCandidate] = useState(() =>
        canCreate || canUpdate
            ? parkedDraft({
                  user: authUser,
                  organization: organization.id,
                  member: me.id,
              })
            : null,
    );
    const [restoring, setRestoring] = useState(Boolean(historyCandidate));
    const [selectedTab, setTab] = useState<(typeof tabs)[number]>(
        canCreate ? 'Compose' : 'Library',
    );
    const [section, setSection] = useState(initialIncoming ? 1 : 0);
    const [history, toggleHistory] = useState(false);
    const [recordId, selectRecord] = useState('');
    const record = records.find((r) => r.id === recordId);
    const canEditDraft = recordId
        ? !!record && canEditRecord(record)
        : canCreate;
    const canAccessTab = (destination: (typeof tabs)[number]) =>
        destination === 'Library' ||
        (destination === 'Compose' && canEditDraft) ||
        (destination === 'Letterheads' && canViewBrands) ||
        (destination === 'Templates' && canViewTemplates);
    const tab = canAccessTab(selectedTab) ? selectedTab : 'Library';
    const [readTemplateId, setReadTemplateId] = useState('');
    const readTemplate = templates.find((entry) => entry.id === readTemplateId);
    const createAttempt = useRef<string | null>(null);
    const [source, setSource] = useState('');
    const [template, setTemplate] = useState<Template>({
        ...starters[0],
        id: '',
        name: '',
    });
    const [brand, setBrand] = useState<Brand>(() =>
        canBrandCreate && !canBrandUpdate
            ? { ...brands[0], uses: [] }
            : brands[0],
    );
    const custom = storedBrands.some((x) => x.id === brand.id);
    const canEditBrand = canBrandCreate || (custom && canBrandUpdate);
    const [note, notify] = useState(() =>
        initialIncoming
            ? t('Transferred for your review. No message has been sent.')
            : '',
    );
    const [revision, setRevision] = useState(0);
    const [dirty, mark] = useState(!!initialIncoming);
    const [replacement, setReplacement] = useState<null | {
        draft: Draft;
        id: string;
        revision: number;
    }>(null);
    const [busy, lock] = useState(false);
    const [checkDraftSave, setCheckDraftSave] = useState(false);
    const [templateBaseline, setTemplateBaseline] = useState<Template | null>(
        null,
    );
    const templating =
        templateBaseline !== null &&
        (templateBaseline.id ? canTemplateUpdate : canTemplateCreate);
    const templateDirty =
        templateBaseline !== null &&
        (['name', 'title', 'body', 'kind', 'closing', 'brandId'] as const).some(
            (key) => template[key] !== templateBaseline[key],
        );

    useEffect(() => {
        if (!historyCandidate) return;
        let active = true;
        let cancel: (() => void) | undefined;
        router.reload({
            only: ['auth', 'organization', 'me', 'entryOperations', 'records'],
            onCancelToken: (token) => {
                cancel = token.cancel;
            },
            onSuccess: (page) => {
                if (!active) return;
                if (
                    parkedDraft(historyCandidate.scope) !== historyCandidate ||
                    !canRestoreDraft(page, historyCandidate)
                ) {
                    clearParkedDraft();
                    notify(
                        t(
                            'The unsaved draft could not be restored. Check the library.',
                        ),
                    );
                    return;
                }
                clearParkedDraft();
                setDraft(historyCandidate.draft);
                selectRecord(historyCandidate.recordId);
                setRevision(historyCandidate.revision);
                createAttempt.current = historyCandidate.attempt;
                setCheckDraftSave(historyCandidate.checkLibrary);
                setSection(historyCandidate.section);
                setSource(historyCandidate.source);
                mark(true);
                notify('');
                if (initialIncoming && historyCandidate.route !== url) {
                    setReplacement({
                        draft: initialDraft,
                        id: '',
                        revision: 0,
                    });
                }
            },
            onNetworkError: () => {
                if (active)
                    notify(
                        t(
                            'The unsaved draft could not be restored. Check the library.',
                        ),
                    );
                return false;
            },
            onFinish: () => {
                if (!active) return;
                setHistoryCandidate(null);
                setRestoring(false);
            },
        });
        return () => {
            active = false;
            cancel?.();
        };
        // Initial history restore only; the reload itself refreshes the page props.
        // Values used for the validation come from that server response.
    }, [historyCandidate, initialDraft, initialIncoming, t, url]);

    useEffect(() => {
        if (
            (!dirty && !templateDirty) ||
            (!canEditDraft && !templating) ||
            restoring
        )
            return;

        const removeGuard = router.on('before', ({ detail: { visit } }) => {
            if (visit.prefetch) return;
            const inStudio =
                visit.url.origin === window.location.origin &&
                (visit.url.pathname.startsWith(base + '/studio/') ||
                    (visit.url.pathname === base &&
                        visit.preserveState &&
                        visit.url.search === window.location.search));
            if (inStudio) return;
            if (!window.confirm(t('Leave and discard unsaved changes?')))
                return false;
            if (dirty) clearParkedDraft();
        });
        const protectUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        const retainForHistory = () => {
            if (!dirty) return;
            parkDraft({
                scope: {
                    user: authUser,
                    organization: organization.id,
                    member: me.id,
                },
                route: url,
                draft,
                recordId,
                revision,
                attempt: createAttempt.current,
                checkLibrary: checkDraftSave || busy,
                source,
                section,
            });
        };

        window.addEventListener('beforeunload', protectUnload);
        window.addEventListener('popstate', retainForHistory);
        return () => {
            removeGuard();
            window.removeEventListener('beforeunload', protectUnload);
            window.removeEventListener('popstate', retainForHistory);
        };
    }, [
        authUser,
        base,
        busy,
        templating,
        canEditDraft,
        checkDraftSave,
        dirty,
        draft,
        me.id,
        organization.id,
        recordId,
        restoring,
        revision,
        section,
        source,
        t,
        templateDirty,
        url,
    ]);

    const options = mergeGroups.flatMap((g) => g.rows);
    const linked = options.find((c) => c.key === source);

    const pick = (changes: Partial<Draft>) => {
        setDraft((d) => ({ ...d, ...changes }));
        mark(true);
        notify('');
    };
    const newBrand = (changes: Partial<Brand>) =>
        setBrand((b) => ({ ...b, ...changes }));
    function openTemplate(next: Template) {
        if (busy || !(next.id ? canTemplateUpdate : canTemplateCreate)) return;
        setTemplate(next);
        setTemplateBaseline(next);
        notify('');
    }

    function closeTemplate() {
        if (busy) return;
        if (
            templateDirty &&
            !window.confirm(t('Discard unsaved template changes?'))
        )
            return;
        setTemplateBaseline(null);
        notify('');
    }

    function edit(changes: Partial<Template>) {
        if (busy) return;
        setTemplate((current) => ({ ...current, ...changes }));
    }

    const resolved = (s: string, body = false) =>
        draft.recipient.trim()
            ? s.replaceAll('{{recipient}}', () =>
                  body
                      ? escaped(draft.recipient.trim())
                      : draft.recipient.trim(),
              )
            : s;

    const readyDraft: Draft = {
        ...draft,
        title: resolved(draft.title),
        body: resolved(draft.body, true),
    };

    const validation =
        !draft.title.trim() ||
        !plainBody(draft.body).trim() ||
        !draft.date ||
        !brandingReady(draft.brand)
            ? t('Enter a subject, body, date and organisation.')
            : readyDraft.title.length > 255 || readyDraft.body.length > 24000
              ? t(
                    'Limit the title to 255 characters and the text to 24,000 characters.',
                )
              : draft.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(draft.email)
                ? t('Enter a valid recipient email address.')
                : '';

    const incomplete = hasGap(
        [
            readyDraft.title,
            readyDraft.body,
            draft.recipient,
            draft.closing,
            draft.brand.contact,
            draft.brand.address,
            draft.brand.footer,
        ].join(' '),
    );

    function replace(nextDraft: Draft, nextId = '', rev = 0, force = false) {
        const nextRecord = records.find((r) => r.id === nextId);
        if (!(nextId ? !!nextRecord && canEditRecord(nextRecord) : canCreate)) {
            if (nextId) {
                selectRecord(nextId);
                setRevision(rev);
                setTab('Library');
            }
            return;
        }
        if (dirty && !force) {
            setReplacement({ draft: nextDraft, id: nextId, revision: rev });
            return;
        }
        setReplacement(null);
        createAttempt.current = null;
        setCheckDraftSave(false);
        selectRecord(nextId);
        setSource('');
        setDraft(nextDraft);
        setRevision(rev);
        setTab('Compose');
        setSection(nextId ? 1 : 0);
        toggleHistory(false);
        notify('');
        mark(nextDraft.imported === true && !nextId);
    }

    function applySource() {
        if (!linked || draft.imported) return;
        const fill = (s: string, body = false) =>
            s.replace(/\{\{(\w+)\}\}/g, (tag, k) =>
                Object.hasOwn(linked.fields, k) && linked.fields[k]
                    ? body
                        ? escaped(linked.fields[k])
                        : linked.fields[k]
                    : tag,
            );
        const title = fill(draft.title),
            body = fill(draft.body, true);
        if (title.length > 255 || body.length > 24000) {
            notify(
                t(
                    'This record is too long. Shorten the document before inserting it.',
                ),
            );
            return;
        }
        pick({
            imported: true,
            recipient: linked.fields.recipient ?? '',
            email: linked.email ?? '',
            title,
            body,
        });
        notify(
            t(
                'Recipient and available fields inserted. Review the result before saving.',
            ),
        );
        setSource('');
    }

    const uncertainSave = () =>
        notify(
            t(
                'Saving could not be confirmed. Check the saved list before retrying.',
            ),
        );

    function checkLibrary() {
        if (!checkDraftSave || busy) return;
        lock(true);
        router.reload({
            only: ['records'],
            onSuccess: () => {
                setCheckDraftSave(false);
                setTab('Library');
                notify(
                    t(
                        'If your draft is listed, reopen it before saving again.',
                    ),
                );
            },
            onFinish: () => lock(false),
            onCancel: uncertainSave,
            onNetworkError: () => {
                uncertainSave();
                return false;
            },
            onHttpException: () => {
                uncertainSave();
                return false;
            },
        });
    }

    function save(ready: boolean) {
        if (busy || checkDraftSave) return;
        if (!canEditDraft || (ready && !canReview)) {
            notify(t('You do not have permission to save this document.'));
            return;
        }
        if (validation) {
            setSection(
                !plainBody(draft.body).trim() && draft.title.trim() ? 1 : 0,
            );
            notify(validation);
            return;
        }
        if (ready && incomplete) {
            notify(
                t(
                    'Replace all bracketed placeholders before marking this document ready.',
                ),
            );
            return;
        }
        if (record && latest(record).number !== revision) {
            notify(
                t(
                    'A newer version exists. Reopen it from the library or save a copy.',
                ),
            );
            return;
        }

        const attempt = recordId
            ? undefined
            : (createAttempt.current ??= crypto.randomUUID());
        lock(true);
        const payload = {
            ready,
            base_revision: recordId ? revision : null,
            ...(attempt ? { create_attempt: attempt } : {}),
            draft: {
                attachments: readyDraft.attachments ?? [],
                kind: readyDraft.kind,
                title: readyDraft.title,
                body: readyDraft.body,
                recipient: readyDraft.recipient,
                email: readyDraft.email,
                date: readyDraft.date,
                reference: readyDraft.reference,
                signer: readyDraft.signer,
                role: readyDraft.role,
                closing: readyDraft.closing,
                imported: !!readyDraft.imported,
                brand: {
                    id: readyDraft.brand.id,
                    name: readyDraft.brand.name,
                    organisation: readyDraft.brand.organisation,
                    address: readyDraft.brand.address,
                    contact: readyDraft.brand.contact,
                    footer: readyDraft.brand.footer,
                    tagline: readyDraft.brand.tagline,
                    ink: readyDraft.brand.ink,
                    accent: readyDraft.brand.accent,
                    typeface: readyDraft.brand.typeface,
                    layout: readyDraft.brand.layout,
                    logoMedia: readyDraft.brand.logoMedia,
                    logo: readyDraft.brand.logo,
                    uses: readyDraft.brand.uses ?? [],
                },
            },
        };
        const options = {
            preserveScroll: true,
            onSuccess: (page: Page) => {
                const saved = page.flash?.savedDocument;
                if (
                    !saved ||
                    typeof saved !== 'object' ||
                    !('id' in saved) ||
                    typeof saved.id !== 'string' ||
                    !('revision' in saved) ||
                    typeof saved.revision !== 'number'
                ) {
                    setCheckDraftSave(true);
                    uncertainSave();
                    return;
                }
                const nextRev = saved.revision;
                createAttempt.current = null;
                selectRecord(saved.id);
                if (!canUpdate) setTab('Library');
                setDraft(readyDraft);
                mark(false);
                setRevision(nextRev);
                notify(
                    t('Version :number saved. Nothing was sent.', {
                        number: nextRev,
                    }),
                );
            },
            onError: (errors: Record<string, string>) => {
                if (errors.create_attempt) setCheckDraftSave(true);
                notify(
                    Object.values(errors)[0] ??
                        t('This document could not be saved.'),
                );
            },
            onFinish: () => lock(false),
            onCancel: () => {
                setCheckDraftSave(true);
                uncertainSave();
            },
            onNetworkError: () => {
                setCheckDraftSave(true);
                uncertainSave();
                return false;
            },
            onHttpException: () => {
                setCheckDraftSave(true);
                uncertainSave();
                return false;
            },
        };
        if (recordId)
            router.put(`${base}/studio/draft/${recordId}`, payload, options);
        else router.post(`${base}/studio/draft`, payload, options);
    }

    function archive(rows: DocumentRecord[], shouldArchive = true) {
        if (!rows.length || !canArchive) return;
        router.post(
            `${base}/studio/archive`,
            {
                ids: rows.map((r) => Number(r.id)),
                archive: shouldArchive,
            },
            {
                preserveScroll: true,
                onError: (errors) =>
                    notify(
                        Object.values(errors)[0] ??
                            t('Could not update document status.'),
                    ),
            },
        );
    }

    function saveTemplate() {
        if (busy) return;
        if (
            !(storedTemplates.some(
                (entry) => entry.name === template.name.trim(),
            )
                ? canTemplateUpdate
                : canTemplateCreate) ||
            !template.name.trim() ||
            !template.title.trim() ||
            !plainBody(template.body).trim()
        ) {
            notify(t('Complete the template name, subject and content first.'));
            return;
        }
        lock(true);
        router.post(
            `${base}/studio/templates`,
            {
                name: template.name.trim(),
                kind: template.kind,
                title: template.title.trim(),
                body: template.body,
                closing: template.closing,
                brand_id: template.brandId,
            },
            {
                preserveScroll: true,
                onSuccess: (page: Page) => {
                    const savedId = page.flash?.savedTemplateId;
                    if (typeof savedId !== 'string') {
                        uncertainSave();
                        return;
                    }
                    setTemplate({ ...template, id: savedId });
                    setTemplateBaseline(null);
                    notify(t('This template is now available to all staff.'));
                },
                onError: (errors) => {
                    notify(
                        Object.values(errors)[0] ??
                            t('Could not save the template.'),
                    );
                },
                onFinish: () => lock(false),
                onCancel: uncertainSave,
                onNetworkError: () => {
                    uncertainSave();
                    return false;
                },
                onHttpException: () => {
                    uncertainSave();
                    return false;
                },
            },
        );
    }

    function saveBrand(copy: boolean) {
        if (busy) return;
        const existingId =
            !copy && /^b(\d+)$/.test(brand.id) ? brand.id.slice(1) : null;
        if (
            !(existingId ? canBrandUpdate : canBrandCreate) ||
            !brandingReady(brand)
        ) {
            notify(t('Add a letterhead name and organisation.'));
            return;
        }
        lock(true);
        const payload = {
            name: brand.name,
            organisation: brand.organisation,
            address: brand.address,
            contact: brand.contact,
            footer: brand.footer,
            ink: brand.ink,
            accent: brand.accent,
            typeface: brand.typeface,
            layout: brand.layout,
            logoMedia: brand.logoMedia,
            logo: brand.logo,
            uses: brand.uses ?? [],
        };
        const options = {
            preserveScroll: true,
            onSuccess: (page: Page) => {
                const savedId = page.flash?.savedBrandId;
                if (typeof savedId !== 'string') {
                    uncertainSave();
                    return;
                }
                setBrand({
                    ...brand,
                    id: savedId,
                    uses: canBrandUpdate ? brand.uses : [],
                });
                notify(
                    t(
                        'Saved for the team. Existing document versions retain their original letterheads.',
                    ),
                );
            },
            onError: (errors: Record<string, string>) => {
                notify(
                    Object.values(errors)[0] ??
                        t('Could not save this letterhead.'),
                );
            },
            onFinish: () => lock(false),
            onCancel: uncertainSave,
            onNetworkError: () => {
                uncertainSave();
                return false;
            },
            onHttpException: () => {
                uncertainSave();
                return false;
            },
        };
        if (existingId)
            router.put(
                `${base}/studio/letterheads/${existingId}`,
                payload,
                options,
            );
        else router.post(`${base}/studio/letterheads`, payload, options);
    }

    async function output(
        action: 'print' | 'copy' | 'docx' | 'eml',
        proof = readyDraft,
    ) {
        if (!canExport) return;
        if (proof === readyDraft && validation) {
            notify(validation);
            return;
        }
        try {
            if (action === 'copy') {
                await navigator.clipboard.writeText(
                    plainText(formatter, proof),
                );
                notify(t('Text copied.'));
            } else if (action === 'print') {
                window.print();
            } else {
                await exportDraft(
                    formatter,
                    proof,
                    action,
                    formatLabel(t, proof.kind),
                );
                notify(
                    action === 'eml'
                        ? t('Email draft downloaded. Nothing was sent.')
                        : t('Editable Word file downloaded.'),
                );
            }
        } catch {
            notify(
                t(
                    'The export could not finish. Check the logo or your browser permissions and try again.',
                ),
            );
        }
    }

    const goToWriting = () => {
        setSection(1);
        requestAnimationFrame(() => {
            const panel = document.getElementById('studio-panel-1');
            panel?.scrollIntoView({ block: 'nearest' });
            panel
                ?.querySelector<HTMLElement>('[contenteditable=true],textarea')
                ?.focus({ preventScroll: true });
        });
    };

    const bodyEditor = (isTemplate = false) => (
        <div className="wide">
            <RichEditor
                heading={
                    isTemplate ? undefined : (
                        <div className="ds-writing-title">
                            {templateIcon(draft.kind)}
                            <strong dir="auto">
                                {readyDraft.title || t('Untitled document')}
                            </strong>
                            <span>{draft.brand.name}</span>
                            <HelpTip label={t('Writing with merge fields')}>
                                {t(
                                    'Insert a field, then fill it in Details or type its value.',
                                )}
                            </HelpTip>
                        </div>
                    )
                }
                value={isTemplate ? template.body : draft.body}
                onChange={(body) =>
                    isTemplate ? edit({ body }) : pick({ body })
                }
                typeface={
                    (isTemplate ? defaultBrand(template.brandId) : draft.brand)
                        .typeface
                }
                pageBreaks
                mergeFields={[
                    'recipient',
                    'organisation',
                    'objective',
                    'items',
                    'terms',
                    'project',
                    'progress',
                    'completed',
                    'risks',
                    'next',
                ]}
            />
        </div>
    );

    const exportsFor = (proof: Draft) =>
        canExport ? (
            <div className="ds-actions">
                <button
                    type="button"
                    aria-label={t('Print / PDF')}
                    className="suite-btn"
                    onClick={() => output('print', proof)}
                >
                    <Printer size={15} />
                    <span>{t('Print / PDF')}</span>
                </button>
                <button
                    type="button"
                    aria-label={t('Word')}
                    className="suite-btn"
                    onClick={() => output('docx', proof)}
                >
                    <Download size={15} />
                    <span>{t('Word')}</span>
                </button>
                <button
                    type="button"
                    aria-label={t('Email draft')}
                    className="suite-btn"
                    onClick={() => output('eml', proof)}
                >
                    <Mail size={15} />
                    <span>{t('Email draft')}</span>
                </button>
                <button
                    type="button"
                    aria-label={t('Copy')}
                    className="suite-btn"
                    onClick={() => output('copy', proof)}
                >
                    <Copy size={15} />
                    <span>{t('Copy')}</span>
                </button>
            </div>
        ) : null;
    const exports = exportsFor(readyDraft);

    const currentBrand =
        tab === 'Templates'
            ? defaultBrand(template.brandId)
            : tab === 'Letterheads'
              ? brand
              : draft.brand;

    if (restoring) {
        return (
            <div className="suite ds-studio" role="status">
                {t('Checking draft access…')}
            </div>
        );
    }

    const areaPanel = (
        <div
            id="studio-area-panel"
            role="tabpanel"
            aria-labelledby={'studio-area-tab-' + tab}
            className="ew-tab-panel ds-area-panel"
        >
            <div className="ds-studio-head">
                <div className="ds-nav">
                    {canCreate ? (
                        <button
                            type="button"
                            className="suite-btn ds-blank"
                            aria-label={t('New document')}
                            onClick={() =>
                                replace({
                                    ...create(starters[0]),
                                    title: '',
                                    body: '',
                                    brand: draft.brand,
                                })
                            }
                        >
                            <Plus size={16} />
                            <span>{t('New document')}</span>
                        </button>
                    ) : !canUpdate &&
                      !canArchive &&
                      !canExport &&
                      !canEditBrand &&
                      !canTemplateCreate &&
                      !canTemplateUpdate ? (
                        <span className="ds-state">{t('View only')}</span>
                    ) : null}
                    {tab === 'Compose' && (
                        <div className="ds-draft-status">
                            <span className="ds-state">
                                {record
                                    ? t('Version :number', {
                                          number: revision,
                                      }) +
                                      ' · ' +
                                      t(record.status)
                                    : t('New document')}
                            </span>
                            {dirty && (
                                <span className="ds-unsaved">
                                    {t('Unsaved')}
                                </span>
                            )}
                            <HelpTip label={t('Saving and sharing documents')}>
                                {t(
                                    'Save a version in the library. Mark ready after review. Email export does not send.',
                                )}
                            </HelpTip>
                        </div>
                    )}
                </div>
                {tab === 'Compose' && (
                    <>
                        <div className="ds-compose-tools">
                            <div className="ds-save-actions">
                                {record && (
                                    <button
                                        type="button"
                                        aria-label={t('Versions')}
                                        className="suite-btn ds-save-aux"
                                        aria-expanded={history}
                                        onClick={() => toggleHistory(!history)}
                                    >
                                        <History size={15} />
                                        <span>{t('Versions')}</span>
                                    </button>
                                )}
                                {record && canCreate && (
                                    <button
                                        type="button"
                                        aria-label={t('Make a copy')}
                                        className="suite-btn ds-save-aux"
                                        onClick={() => {
                                            createAttempt.current = null;
                                            setCheckDraftSave(false);
                                            selectRecord('');
                                            setRevision(0);
                                            pick({ reference: stamp() });
                                        }}
                                    >
                                        <Copy size={15} />
                                        <span>{t('Make a copy')}</span>
                                    </button>
                                )}
                                <button
                                    type="button"
                                    aria-label={t('Save draft')}
                                    className="suite-btn"
                                    disabled={
                                        busy || !canEditDraft || checkDraftSave
                                    }
                                    onClick={() => save(false)}
                                >
                                    <Save size={15} />
                                    <span>{t('Save draft')}</span>
                                </button>
                                {canReview && (
                                    <button
                                        type="button"
                                        aria-label={t('Mark ready')}
                                        className="suite-btn primary"
                                        disabled={
                                            busy ||
                                            !canEditDraft ||
                                            checkDraftSave
                                        }
                                        onClick={() => save(true)}
                                    >
                                        <Check size={15} />
                                        <span>{t('Mark ready')}</span>
                                    </button>
                                )}
                            </div>
                        </div>
                    </>
                )}
            </div>
            {(note || checkDraftSave) && (
                <div className="ds-note suite-head">
                    <span role="status">
                        {note ||
                            t(
                                'Saving could not be confirmed. Check the saved list before retrying.',
                            )}
                    </span>
                    {checkDraftSave && (
                        <button
                            type="button"
                            className="suite-btn"
                            disabled={busy}
                            onClick={checkLibrary}
                        >
                            {t('Check library')}
                        </button>
                    )}
                </div>
            )}
            {replacement && (
                <div className="ds-note suite-head" role="alert">
                    <strong>{t('Replace unsaved changes?')}</strong>
                    <div className="suite-row">
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => {
                                setReplacement(null);
                                setTab('Compose');
                            }}
                        >
                            {t('Keep editing')}
                        </button>
                        <button
                            type="button"
                            className="suite-btn danger"
                            onClick={() =>
                                replace(
                                    replacement.draft,
                                    replacement.id,
                                    replacement.revision,
                                    true,
                                )
                            }
                        >
                            {t('Replace draft')}
                        </button>
                    </div>
                </div>
            )}
            {tab === 'Compose' && (
                <>
                    {record && history && (
                        <div className="suite-card ds-history">
                            <h3>{t('Six most recent versions')}</h3>
                            {record.revisions.map((v) => (
                                <div key={v.number} className="suite-head">
                                    <span>
                                        {t('Version :number', {
                                            number: v.number,
                                        })}{' '}
                                        · {v.by} · {formatter.dateTime(v.at)}
                                    </span>
                                    <button
                                        type="button"
                                        className="suite-btn"
                                        onClick={() => {
                                            pick(hydrateDraft(v.draft));
                                            toggleHistory(false);
                                            notify(
                                                t(
                                                    'Version :number loaded. Save to keep it as a new version.',
                                                    { number: v.number },
                                                ),
                                            );
                                        }}
                                    >
                                        <Undo2 size={14} />
                                        {t('Load version :number', {
                                            number: v.number,
                                        })}
                                    </button>
                                </div>
                            ))}
                        </div>
                    )}
                    <div className="ew-tab-frame ds-compose-frame">
                        <TabList
                            id="studio"
                            label={t('Compose sections')}
                            items={[
                                {
                                    id: '0',
                                    label: t('Details'),
                                    icon: Settings2,
                                    panelId: 'studio-panel-0',
                                },
                                {
                                    id: '1',
                                    label: t('Write'),
                                    icon: PenLine,
                                    panelId: 'studio-panel-1',
                                },
                                {
                                    id: '2',
                                    label: t('Preview'),
                                    icon: Eye,
                                    panelId: 'studio-panel-2',
                                },
                            ]}
                            value={String(section)}
                            onChange={(key) => setSection(Number(key))}
                            attached
                        />
                        <div
                            id="studio-panel-0"
                            role="tabpanel"
                            aria-labelledby="studio-tab-0"
                            hidden={section !== 0}
                            className="ew-tab-panel ds-details"
                        >
                            <section className="suite-card ds-controls">
                                <h3 className="ds-label">
                                    <FileText size={18} />
                                    {t('Document details')}
                                </h3>
                                <div className="suite-form">
                                    <label>
                                        {t('Starting template')}
                                        <select
                                            value=""
                                            onChange={(e) => {
                                                const t = templates.find(
                                                    (x) =>
                                                        x.id === e.target.value,
                                                );
                                                if (t) replace(create(t));
                                            }}
                                        >
                                            <option value="">
                                                {t('Choose a template')}
                                            </option>
                                            {templates.map((entry) => (
                                                <option
                                                    key={entry.id}
                                                    value={entry.id}
                                                >
                                                    {templateName(t, entry)}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <BrandChooser
                                        rows={brands}
                                        brand={draft.brand}
                                        change={(b) => pick({ brand: b })}
                                    />
                                    <label>
                                        {t('Document type')}
                                        <select
                                            value={draft.kind}
                                            onChange={(e) => {
                                                const kind = e.target
                                                    .value as Draft['kind'];
                                                const prior = forTemplate(
                                                    starters.find(
                                                        (s) =>
                                                            s.kind ===
                                                            draft.kind,
                                                    ) ?? starters[0],
                                                );
                                                const nextBrand =
                                                    draft.brand.id === prior.id
                                                        ? forTemplate(
                                                              starters.find(
                                                                  (s) =>
                                                                      s.kind ===
                                                                      kind,
                                                              ) ?? starters[0],
                                                          )
                                                        : draft.brand;
                                                pick({
                                                    kind,
                                                    brand: nextBrand,
                                                });
                                            }}
                                        >
                                            {formats.map((f) => (
                                                <option key={f} value={f}>
                                                    {formatLabel(t, f)}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        {t('Issue date')}
                                        <DateField
                                            label={t('Issue date')}
                                            emptyLabel={t('Select a date')}
                                            required
                                            value={draft.date}
                                            onChange={(date) => pick({ date })}
                                        />
                                    </label>
                                    <MediaField
                                        label={t('Attach files')}
                                        spaceKey={
                                            record?.mediaSpace ?? 'shared'
                                        }
                                        multiple
                                        accept="all"
                                        value={draft.attachments}
                                        onChange={(attachments) =>
                                            pick({ attachments })
                                        }
                                    />
                                    <label className="wide">
                                        {t('Subject or title')}
                                        <input
                                            value={draft.title}
                                            maxLength={255}
                                            onChange={(e) =>
                                                pick({ title: e.target.value })
                                            }
                                        />
                                    </label>
                                    <label className="wide">
                                        {t('Reference')}
                                        <input
                                            maxLength={255}
                                            value={draft.reference}
                                            onChange={(e) =>
                                                pick({
                                                    reference: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                </div>
                            </section>
                            <section className="suite-card ds-controls">
                                <h3 className="ds-label">
                                    <ContactRound size={18} />
                                    {t('Recipient and signature')}
                                    <HelpTip label={t('Inserting details')}>
                                        {t(
                                            'Choose a record to fill matching fields. Check the result before saving.',
                                        )}
                                    </HelpTip>
                                </h3>
                                <div className="suite-form">
                                    {draft.imported && (
                                        <div className="wide ds-label">
                                            <Check size={15} />{' '}
                                            {t('Record inserted')}
                                            <HelpTip
                                                label={t('Changing records')}
                                            >
                                                {t(
                                                    'Start a new draft to insert a different record.',
                                                )}
                                            </HelpTip>
                                        </div>
                                    )}
                                    {options.length > 0 && !draft.imported && (
                                        <div className="wide ds-link">
                                            <label>
                                                {t('Insert details from')}
                                                <select
                                                    value={source}
                                                    onChange={(e) =>
                                                        setSource(
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        {t('Choose a record')}
                                                    </option>
                                                    {mergeGroups
                                                        .filter(
                                                            (g) =>
                                                                g.rows.length,
                                                        )
                                                        .map((g) => (
                                                            <optgroup
                                                                key={g.name}
                                                                label={t(
                                                                    g.name,
                                                                )}
                                                            >
                                                                {g.rows.map(
                                                                    (r) => (
                                                                        <option
                                                                            key={
                                                                                r.key
                                                                            }
                                                                            value={
                                                                                r.key
                                                                            }
                                                                        >
                                                                            {
                                                                                r.label
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </optgroup>
                                                        ))}
                                                </select>
                                            </label>
                                            <button
                                                type="button"
                                                className="suite-btn"
                                                disabled={!linked}
                                                onClick={applySource}
                                            >
                                                {t('Insert details')}
                                            </button>
                                        </div>
                                    )}
                                    <label>
                                        {t('Recipient')}
                                        <input
                                            maxLength={500}
                                            value={draft.recipient}
                                            onChange={(e) =>
                                                pick({
                                                    recipient: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Recipient email')}
                                        <input
                                            type="email"
                                            maxLength={255}
                                            value={draft.email}
                                            onChange={(e) =>
                                                pick({ email: e.target.value })
                                            }
                                        />
                                    </label>
                                    <label className="wide">
                                        {t('Sign-off')}
                                        <input
                                            maxLength={255}
                                            value={draft.closing}
                                            onChange={(e) =>
                                                pick({
                                                    closing: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Signed by')}
                                        <input
                                            maxLength={255}
                                            value={draft.signer}
                                            onChange={(e) =>
                                                pick({ signer: e.target.value })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Position')}
                                        <input
                                            maxLength={255}
                                            value={draft.role}
                                            onChange={(e) =>
                                                pick({ role: e.target.value })
                                            }
                                        />
                                    </label>
                                </div>
                            </section>
                            <div className="ds-continue">
                                <button
                                    type="button"
                                    className="suite-btn primary"
                                    onClick={goToWriting}
                                >
                                    <FilePenLine size={16} />{' '}
                                    {t('Write document')}
                                </button>
                            </div>
                        </div>
                        <div
                            id="studio-panel-1"
                            role="tabpanel"
                            aria-labelledby="studio-tab-1"
                            hidden={section !== 1}
                            className="ew-tab-panel ds-writing"
                        >
                            <SplitPane
                                id="studio-write"
                                startLabel={t('Editor')}
                                endLabel={t('Live preview')}
                                defaultSize={52}
                                min={30}
                                max={72}
                                stackBelow={900}
                                collapsibleEnd
                                start={bodyEditor()}
                                end={
                                    <Paper
                                        d={readyDraft}
                                        active={section === 1}
                                    />
                                }
                            />
                        </div>
                        <div
                            id="studio-panel-2"
                            role="tabpanel"
                            aria-labelledby="studio-tab-2"
                            hidden={section !== 2}
                            className="ew-tab-panel"
                        >
                            <Paper
                                d={readyDraft}
                                active={section === 2}
                                tools={
                                    <>
                                        {incomplete && (
                                            <div
                                                className="ds-label ds-review"
                                                role="group"
                                                aria-label={t(
                                                    'Fields to review',
                                                )}
                                            >
                                                <FileCheck2 size={16} />
                                                <span>
                                                    {t('Fields to review')}
                                                </span>
                                                <HelpTip
                                                    label={t(
                                                        'Review unfinished fields',
                                                    )}
                                                >
                                                    {t(
                                                        'Replace bracketed placeholders before marking the document ready.',
                                                    )}
                                                </HelpTip>
                                            </div>
                                        )}
                                        {exports}
                                    </>
                                }
                            />
                        </div>
                    </div>
                </>
            )}
            {tab === 'Library' && !canEditDraft && record && (
                <section className="suite-card ds-controls">
                    <div className="suite-head">
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => {
                                selectRecord('');
                                setTab('Library');
                            }}
                        >
                            {t('Back to library')}
                        </button>
                        <label>
                            {t('Version')}
                            <select
                                value={revision}
                                onChange={(e) =>
                                    setRevision(Number(e.target.value))
                                }
                            >
                                {record.revisions.map((v) => (
                                    <option key={v.number} value={v.number}>
                                        {t('Version :number', {
                                            number: v.number,
                                        })}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <Paper
                        d={hydrateDraft(
                            (
                                record.revisions.find(
                                    (v) => v.number === revision,
                                ) ?? latest(record)
                            ).draft,
                        )}
                        tools={exportsFor(
                            hydrateDraft(
                                (
                                    record.revisions.find(
                                        (v) => v.number === revision,
                                    ) ?? latest(record)
                                ).draft,
                            ),
                        )}
                    />
                </section>
            )}
            {tab === 'Library' && (canEditDraft || !record) && (
                <div className="suite-card">
                    <DataTable<DocumentRecord>
                        rows={records}
                        allowExport={canExport}
                        title={t('Saved correspondence')}
                        empty={t(
                            'Save your first draft to keep a version here.',
                        )}
                        columns={[
                            {
                                key: 'title',
                                label: t('Subject'),
                                value: (r) => latest(r).draft.title,
                                render: (r) => (
                                    <div className="ds-record-title">
                                        <button
                                            type="button"
                                            className="ds-link-title"
                                            onClick={() =>
                                                replace(
                                                    hydrateDraft(
                                                        latest(r).draft,
                                                    ),
                                                    r.id,
                                                    latest(r).number,
                                                )
                                            }
                                        >
                                            {latest(r).draft.title}
                                        </button>
                                        {r.internalReference && (
                                            <small
                                                title={t('Internal reference')}
                                            >
                                                <bdi
                                                    aria-label={`${t('Internal reference')}: ${r.internalReference}`}
                                                >
                                                    {r.internalReference}
                                                </bdi>
                                            </small>
                                        )}
                                    </div>
                                ),
                            },
                            {
                                key: 'internalReference',
                                hidden: true,
                                phone: 'hide',
                                label: t('Internal reference'),
                                value: (r) => r.internalReference ?? '',
                                render: (r) =>
                                    r.internalReference ? (
                                        <bdi>{r.internalReference}</bdi>
                                    ) : (
                                        '—'
                                    ),
                            },
                            {
                                key: 'type',
                                phone: 'meta',
                                label: t('Type'),
                                value: (r) =>
                                    formatLabel(t, latest(r).draft.kind),
                                filter: true,
                            },
                            {
                                key: 'recipient',
                                label: t('Recipient'),
                                value: (r) => latest(r).draft.recipient,
                            },
                            {
                                key: 'owner',
                                label: t('Author'),
                                value: (r) => r.ownerName,
                                filter: true,
                            },
                            {
                                key: 'version',
                                label: t('Version'),
                                value: (r) => latest(r).number,
                            },
                            {
                                key: 'status',
                                phone: 'meta',
                                label: t('Status'),
                                value: (r) => t(r.status),
                                filter: true,
                                render: (r) => (
                                    <span className="suite-pill">
                                        {t(r.status)}
                                    </span>
                                ),
                            },
                            {
                                key: 'updated',
                                phone: 'meta',
                                label: t('Saved'),
                                value: (r) => latest(r).at,
                                render: (r) =>
                                    dateLabel(
                                        formatter,
                                        latest(r).at.slice(0, 10),
                                    ),
                            },
                        ]}
                        actions={(r) => [
                            {
                                icon: actionIcons.open,
                                label: t('Open document'),
                                run: () =>
                                    replace(
                                        hydrateDraft(latest(r).draft),
                                        r.id,
                                        latest(r).number,
                                    ),
                            },
                            ...(canCreate
                                ? [
                                      {
                                          icon: actionIcons.duplicate,
                                          label: t('Duplicate'),
                                          run: () =>
                                              replace({
                                                  ...hydrateDraft(
                                                      latest(r).draft,
                                                  ),
                                                  reference: stamp(),
                                                  date: today(),
                                              }),
                                      },
                                  ]
                                : []),
                            ...(canArchive
                                ? [
                                      {
                                          icon:
                                              r.status === 'Archived'
                                                  ? actionIcons.reopen
                                                  : actionIcons.archive,
                                          label:
                                              r.status === 'Archived'
                                                  ? t('Reopen draft')
                                                  : t('Archive'),
                                          run: () =>
                                              archive(
                                                  [r],
                                                  r.status !== 'Archived',
                                              ),
                                      },
                                  ]
                                : []),
                        ]}
                        bulk={
                            canArchive
                                ? [
                                      {
                                          icon: actionIcons.archive,
                                          label: t('Archive'),
                                          run: (rows) => archive(rows, true),
                                      },
                                      {
                                          icon: actionIcons.reopen,
                                          label: t('Return to drafts'),
                                          run: (rows) => archive(rows, false),
                                      },
                                  ]
                                : undefined
                        }
                    />
                </div>
            )}
            {tab === 'Letterheads' && canViewBrands && (
                <div className="ds-split">
                    <div className="suite-card ds-controls">
                        <div className="suite-head">
                            <h3>{t('Team stationery')}</h3>
                            {canEditDraft && (
                                <button
                                    type="button"
                                    className="suite-btn"
                                    disabled={!brandingReady(brand)}
                                    onClick={() => {
                                        pick({ brand });
                                        setTab('Compose');
                                        setSection(0);
                                    }}
                                >
                                    {t('Apply to draft')}
                                </button>
                            )}
                        </div>
                        <div className="ds-brand-list">
                            {brands.map((b) => (
                                <button
                                    key={b.id}
                                    type="button"
                                    onClick={() => {
                                        setBrand(
                                            canBrandCreate && !canBrandUpdate
                                                ? { ...b, uses: [] }
                                                : b,
                                        );
                                        notify('');
                                    }}
                                    aria-pressed={b.id === brand.id}
                                >
                                    <span
                                        style={{
                                            background:
                                                'linear-gradient(112deg, ' +
                                                b.ink +
                                                ' 64%, ' +
                                                b.accent +
                                                ' 65%)',
                                        }}
                                    ></span>
                                    <b>{b.name}</b>
                                    <small>{t(b.layout)}</small>
                                </button>
                            ))}
                        </div>
                        {!canEditBrand ? (
                            <div className="ds-label">
                                <ShieldCheck size={16} />
                                {t('View only')}
                                <HelpTip label={t('Letterhead permissions')}>
                                    {t(
                                        'You can use saved letterheads. Only authorised staff can edit them.',
                                    )}
                                </HelpTip>
                            </div>
                        ) : (
                            <>
                                <div className="suite-form">
                                    <label>
                                        {t('Letterhead name')}
                                        <input
                                            maxLength={120}
                                            value={brand.name}
                                            onChange={(e) =>
                                                newBrand({
                                                    name: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Organisation')}
                                        <input
                                            maxLength={180}
                                            value={brand.organisation}
                                            onChange={(e) =>
                                                newBrand({
                                                    organisation:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label className="wide">
                                        {t('Postal address')}
                                        <textarea
                                            maxLength={500}
                                            rows={2}
                                            value={brand.address}
                                            onChange={(e) =>
                                                newBrand({
                                                    address: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label className="wide">
                                        {t('Contact line')}
                                        <input
                                            maxLength={500}
                                            value={brand.contact}
                                            onChange={(e) =>
                                                newBrand({
                                                    contact: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label className="wide">
                                        {t('Footer')}
                                        <input
                                            maxLength={500}
                                            value={brand.footer}
                                            onChange={(e) =>
                                                newBrand({
                                                    footer: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Layout')}
                                        <select
                                            value={brand.layout}
                                            onChange={(e) =>
                                                newBrand({
                                                    layout: e.target
                                                        .value as Brand['layout'],
                                                })
                                            }
                                        >
                                            {[
                                                'Classic',
                                                'Band',
                                                'Editorial',
                                            ].map((x) => (
                                                <option key={x} value={x}>
                                                    {t(x)}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        {t('Typeface')}
                                        <select
                                            value={brand.typeface}
                                            onChange={(e) =>
                                                newBrand({
                                                    typeface: e.target
                                                        .value as Brand['typeface'],
                                                })
                                            }
                                        >
                                            {[
                                                'Georgia',
                                                'Arial',
                                                'Cambria',
                                            ].map((x) => (
                                                <option key={x}>{x}</option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        {t('Ink colour')}
                                        <input
                                            type="color"
                                            value={brand.ink}
                                            onChange={(e) =>
                                                newBrand({
                                                    ink: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Accent colour')}
                                        <input
                                            type="color"
                                            value={brand.accent}
                                            onChange={(e) =>
                                                newBrand({
                                                    accent: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <MediaField
                                        label={t('Choose logo')}
                                        spaceKey="brand"
                                        value={
                                            brand.logoMedia
                                                ? [brand.logoMedia]
                                                : []
                                        }
                                        onChange={([file]) =>
                                            newBrand({
                                                logo: file?.url ?? '',
                                                logoMedia: file ?? null,
                                            })
                                        }
                                    />{' '}
                                </div>
                                <div className="suite-row">
                                    <button
                                        type="button"
                                        className="suite-btn"
                                        onClick={() =>
                                            newBrand({
                                                logoMedia: null,
                                                logo: 'mark',
                                            })
                                        }
                                    >
                                        {t('Original logo')}
                                    </button>
                                    <button
                                        type="button"
                                        className="suite-btn"
                                        onClick={() =>
                                            newBrand({
                                                logoMedia: null,
                                                logo: '',
                                            })
                                        }
                                    >
                                        {t('Text only')}
                                    </button>
                                </div>
                                <fieldset className="ds-defaults">
                                    <legend>
                                        <span className="ds-label">
                                            {t('Default letterhead for')}
                                            <HelpTip
                                                label={t('Letterhead defaults')}
                                            >
                                                {t(
                                                    'Defaults apply to new drafts and imports. Saved versions and custom templates keep their letterheads.',
                                                )}
                                            </HelpTip>
                                        </span>
                                    </legend>
                                    <div>
                                        {formats.map((kind) => (
                                            <label key={kind}>
                                                <input
                                                    type="checkbox"
                                                    disabled={
                                                        !canBrandUpdate &&
                                                        storedBrands.some((b) =>
                                                            b.uses?.includes(
                                                                kind,
                                                            ),
                                                        )
                                                    }
                                                    checked={
                                                        !!brand.uses?.includes(
                                                            kind,
                                                        )
                                                    }
                                                    onChange={(e) =>
                                                        newBrand({
                                                            uses: e.target
                                                                .checked
                                                                ? [
                                                                      ...(brand.uses ??
                                                                          []),
                                                                      kind,
                                                                  ]
                                                                : (
                                                                      brand.uses ??
                                                                      []
                                                                  ).filter(
                                                                      (k) =>
                                                                          k !==
                                                                          kind,
                                                                  ),
                                                        })
                                                    }
                                                />
                                                {formatLabel(t, kind)}
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                                <div className="suite-row">
                                    {custom && canBrandCreate && (
                                        <button
                                            type="button"
                                            className={
                                                canBrandUpdate
                                                    ? 'suite-btn'
                                                    : 'suite-btn primary'
                                            }
                                            disabled={busy}
                                            onClick={() => saveBrand(true)}
                                        >
                                            {t('Save a copy')}
                                        </button>
                                    )}
                                    {(custom
                                        ? canBrandUpdate
                                        : canBrandCreate) && (
                                        <button
                                            type="button"
                                            className="suite-btn primary"
                                            disabled={busy}
                                            onClick={() => saveBrand(false)}
                                        >
                                            <Save size={15} />
                                            {custom
                                                ? t('Update letterhead')
                                                : t('Save team letterhead')}
                                        </button>
                                    )}
                                </div>
                            </>
                        )}
                    </div>
                    <Paper d={{ ...readyDraft, brand: currentBrand }} />
                </div>
            )}
            {tab === 'Templates' &&
                canViewTemplates &&
                (!templating ? (
                    <>
                        <div className="suite-head">
                            <div>
                                <h3 className="ds-label">
                                    {t('Start with a template')}
                                    <HelpTip label={t('Using a template')}>
                                        {t(
                                            'Choose a template, then insert a record in Details.',
                                        )}
                                    </HelpTip>
                                </h3>
                            </div>
                            {canTemplateCreate && (
                                <button
                                    type="button"
                                    className="suite-btn"
                                    disabled={busy}
                                    onClick={() =>
                                        openTemplate({
                                            ...starters[0],
                                            id: '',
                                            name: '',
                                            title: '',
                                            body: '',
                                        })
                                    }
                                >
                                    <Plus size={15} />
                                    {t('New template')}
                                </button>
                            )}
                        </div>
                        <div className="ds-templates">
                            {templates.map((entry) => {
                                const shared = storedTemplates.some(
                                    (row) => row.id === entry.id,
                                );
                                return (
                                    <div
                                        className="suite-card ds-template-card"
                                        data-format={
                                            formatPresentation(entry.kind).key
                                        }
                                        key={entry.id}
                                    >
                                        <div className="suite-head">
                                            <span className="ds-template-icon">
                                                {templateIcon(entry.kind)}
                                            </span>
                                            <small className="suite-muted">
                                                {shared
                                                    ? t('Team')
                                                    : t('Built-in')}
                                            </small>
                                        </div>
                                        <div>
                                            <h3>{templateName(t, entry)}</h3>
                                            <small className="suite-muted">
                                                {formatLabel(t, entry.kind)} ·{' '}
                                                {forTemplate(entry).name}
                                            </small>
                                            {!shared && (
                                                <p>
                                                    {t(
                                                        formatPresentation(
                                                            entry.kind,
                                                        ).description,
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <div className="suite-row">
                                            <button
                                                type="button"
                                                className="suite-btn"
                                                onClick={() =>
                                                    canCreate
                                                        ? replace(create(entry))
                                                        : setReadTemplateId(
                                                              entry.id,
                                                          )
                                                }
                                            >
                                                {t(
                                                    canCreate
                                                        ? 'Use template'
                                                        : 'Preview',
                                                )}
                                            </button>
                                            {(shared
                                                ? canTemplateUpdate
                                                : canTemplateCreate) && (
                                                <button
                                                    type="button"
                                                    className="suite-btn"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        openTemplate(
                                                            shared
                                                                ? entry
                                                                : {
                                                                      ...entry,
                                                                      id: '',
                                                                      name:
                                                                          entry.name +
                                                                          ' copy',
                                                                  },
                                                        )
                                                    }
                                                >
                                                    {shared
                                                        ? t('Edit')
                                                        : t('Customise')}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                        {!canCreate && readTemplate && (
                            <Paper d={create(readTemplate)} />
                        )}
                    </>
                ) : (
                    <div className="ds-split">
                        <div className="suite-card ds-controls">
                            <div className="suite-head">
                                <h3 className="ds-label">
                                    {t('Shared template')}
                                    <HelpTip label={t('Template privacy')}>
                                        {t(
                                            'Staff can see shared templates. Use fields instead of private details.',
                                        )}
                                    </HelpTip>
                                </h3>
                                <button
                                    type="button"
                                    className="suite-btn"
                                    disabled={busy}
                                    onClick={closeTemplate}
                                >
                                    {t('Back to templates')}
                                </button>
                            </div>
                            <div className="suite-form">
                                <label className="wide">
                                    {t('Template name')}
                                    <input
                                        maxLength={140}
                                        value={template.name}
                                        readOnly={
                                            !!templateBaseline?.id &&
                                            !canTemplateCreate
                                        }
                                        onChange={(e) =>
                                            edit({ name: e.target.value })
                                        }
                                    />
                                </label>
                                <label>
                                    {t('Document type')}
                                    <select
                                        value={template.kind}
                                        onChange={(e) =>
                                            edit({
                                                kind: e.target
                                                    .value as Draft['kind'],
                                            })
                                        }
                                    >
                                        {formats.map((f) => (
                                            <option key={f} value={f}>
                                                {formatLabel(t, f)}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <BrandChooser
                                    rows={brands}
                                    brand={currentBrand}
                                    change={(b) => edit({ brandId: b.id })}
                                />
                                <label className="wide">
                                    {t('Default subject')}
                                    <input
                                        maxLength={255}
                                        value={template.title}
                                        onChange={(e) =>
                                            edit({ title: e.target.value })
                                        }
                                    />
                                </label>
                                {bodyEditor(true)}
                                <label className="wide">
                                    {t('Sign-off')}
                                    <input
                                        maxLength={255}
                                        value={template.closing}
                                        onChange={(e) =>
                                            edit({ closing: e.target.value })
                                        }
                                    />
                                </label>
                            </div>
                            <button
                                type="button"
                                className="suite-btn primary"
                                disabled={
                                    busy ||
                                    !(storedTemplates.some(
                                        (entry) =>
                                            entry.name === template.name.trim(),
                                    )
                                        ? canTemplateUpdate
                                        : canTemplateCreate)
                                }
                                onClick={saveTemplate}
                            >
                                {t('Save team template')}
                            </button>
                        </div>
                        <Paper
                            d={{
                                ...create(template),
                                reference: draft.reference,
                            }}
                        />
                    </div>
                ))}
        </div>
    );

    return (
        <div className="suite ds-studio">
            <Head title={`${t('Document studio')} — ${organization.name}`} />
            <div className="ew-tab-frame ds-area-frame">
                <TabList
                    id="studio-area"
                    label={t('Document studio')}
                    items={tabs
                        .map((destination, i) => ({
                            id: destination,
                            label: t(destination),
                            icon: tabIcons[i],
                            panelId: 'studio-area-panel',
                        }))
                        .filter((item) => canAccessTab(item.id))}
                    value={tab}
                    onChange={(destination) => {
                        setTab(destination);
                        notify('');
                        setReplacement(null);
                    }}
                    attached
                />
                {areaPanel}
            </div>
        </div>
    );
}

DocumentsIndex.layout = {
    breadcrumbs: [{ title: 'Document studio', href: '#' }],
};
