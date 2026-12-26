import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { MediaField } from '@/components/design-system/MediaPicker';
import { EditorTabs } from './EditorTabs';
import { TabList } from './TabList';
import { CmsLocalePicker } from './CmsLocalePicker';
import { CmsContentInspector } from './CmsContentInspector';
import { CmsDesignPanel } from './CmsDesignPanel';
import { CmsNativePreview } from './CmsNativePreview';
import {
    CMS_LANGUAGES,
    CMS_LANGUAGE_NAMES,
    cmsLocaleStatus,
    cmsCopyComplete,
} from './cms-locales';
import { HelpTip } from './HelpTip';
import { PreviewFrame } from './PreviewFrame';
import { RichEditor, RichText } from './RichEditor';
import { useEffect, useRef, useState, type ComponentType } from 'react';
import type { CmsOfferEditorViewProps } from './CmsOfferEditor';
import {
    ArrowLeft,
    BookOpenText,
    SlidersHorizontal,
    Files,
    ChevronDown,
    Clock3,
    ExternalLink,
    Eye,
    FilePenLine,
    FolderPlus,
    Globe2,
    History,
    Images,
    Monitor,
    Smartphone,
    LayoutGrid,
    Rows3,
    PencilLine,
    Plus,
    RotateCcw,
    Save,
    Search,
    Undo2,
} from 'lucide-react';
import { Glyph } from '@/pages/site/components/Glyph';
import { icons } from '@/pages/site/lib/icons';
import { money, serviceNames } from './cmsModel';
import type {
    Content,
    Copy,
    Entry,
    EntryKind,
    Lang,
    Service,
} from './cmsModel';
import { siteImage } from '@/lib/media-slots';

// Verbatim port of the prototype's office/CMS.tsx. The prototype wrote to a
// shared demo state; here each screen passes its records in `entries` and
// persists through `onSave` (Laravel routes), so the same editor serves the
// website CMS (Publishing) and Offers & pricing (Catalogue).
export type CmsSaveAction = 'draft' | 'publish' | 'hide';
export type CmsProps = {
    view: 'cms' | 'offers';
    entries: Entry[];
    /** Open record id, or new-work / new-article / new-offer. */
    id: string | null;
    /** Signed-in member id: scopes the tab-local working copies. */
    member: string;
    go: (view: 'cms' | 'offers', id?: string) => void;
    /** Persist; resolves true when the server accepted the change. */
    onSave: (input: {
        id?: string;
        kind: EntryKind;
        content: Content;
        action: CmsSaveAction;
    }) => Promise<boolean>;
    /** Public address of a record in one language. */
    liveUrl: (entry: Entry, lang: Lang) => string;
    /** Public address of the homepage, for the homepage and story preview. */
    homeUrl: (lang: Lang) => string;
    /** Same-origin native homepage for an in-memory content proof; distinct from published links. */
    proofHomeUrl?: (lang: Lang) => string;
    offersUrl?: string;
    canPublish?: boolean;
    /** Optional catalogue layout; persistence and validation remain here. */
    offerEditor?: ComponentType<CmsOfferEditorViewProps>;
};
type PanelProps = CmsProps;

export const names: Record<EntryKind, string> = {
    home: 'Homepage',
    story: 'Our story',
    service: 'Service',
    offer: 'Offer',
    work: 'Showcase',
    article: 'Article',
};
const photos: Record<string, string> = {
    kit: 'Brand kit',
    console: 'Console',
    atelier: 'Atelier',
    school: 'School',
    studio: 'Studio',
    identity: 'Identity',
    technology: 'Software',
    environment: 'Spaces',
};
const languages = CMS_LANGUAGES;
const languageNames = CMS_LANGUAGE_NAMES;
const scopeFields = [
    {
        key: 'before',
        icon: 'messages',
        en: 'Before we begin',
        hint: {
            en: 'What will you review with the client before agreeing the scope?',
        },
    },
    {
        key: 'deliverables',
        icon: 'hand',
        en: 'What you receive',
        hint: {
            en: 'Name the equipment, files, access or finished work you will hand over.',
        },
    },
    {
        key: 'after',
        icon: 'support',
        en: 'After handover',
        hint: {
            en: 'What support is included? Specify any time limits or exclusions.',
        },
    },
] as const;
const blank: Copy = { title: '', summary: '', body: '' };
const empty: Content = {
    en: { ...blank },
    fr: { ...blank },
    image: 'studio',
    service: 'unsure',
    price: 0,
    icon: 'layers',
};
const timestamp = (formatter: Formatter, at: string) => formatter.dateTime(at);
export const photo = (name: string) =>
    ['kit', 'console', 'atelier'].includes(name)
        ? siteImage(name)
        : siteImage(Object.hasOwn(photos, name) ? name : 'studio', 640);
// An offer's card should not suggest artwork when its assigned media is absent.
function OfferIndexCover({ src }: { src: string }) {
    const image = useRef<HTMLImageElement>(null);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        if (image.current?.complete && image.current.naturalWidth === 0)
            setFailed(true);
    }, []);
    if (failed) return null;

    return (
        <img
            ref={image}
            src={src}
            alt=""
            width={60}
            height={45}
            loading="lazy"
            onError={() => setFailed(true)}
        />
    );
}

export const same = (a: Content | null, b: Content | null) =>
    JSON.stringify(a) === JSON.stringify(b);
export const status = (item: Entry) =>
    !item.published
        ? 'Draft'
        : same(item.draft, item.published)
          ? 'Published'
          : 'Draft changes';
const heading = (draft: Content) =>
    draft.en.title.trim() || draft.fr.title.trim() || 'Untitled';
export const keyFor = (member: string, id: string) =>
    'ew-editor:' + member + ':' + id;
type LocalCopy = { base: string; content: Content };

// A tab-local working copy protects unfinished typing between screens.
// Only explicit save and publish actions write to the shared workspace.
export function readCopy(key: string) {
    try {
        const data = JSON.parse(
            sessionStorage.getItem(key) ?? 'null',
        ) as LocalCopy | null;
        return data?.content?.en && data.content.fr ? data : null;
    } catch {
        return null;
    }
}

function remember(key: string, data: LocalCopy | null) {
    try {
        if (data) sessionStorage.setItem(key, JSON.stringify(data));
        else sessionStorage.removeItem(key);
        return true;
    } catch {
        return false;
    }
}

export function CMS(props: PanelProps) {
    const formatter = useFormat();
    const { t, locale } = useT();
    const primaryLanguage: Lang = locale === 'fr' ? 'fr' : 'en';
    const secondaryLanguage: Lang = primaryLanguage === 'fr' ? 'en' : 'fr';
    const { entries, view, id, member, go } = props;
    const pricing = view === 'offers';
    const [query, setQuery] = useState('');
    const [gallery, setGallery] = useState(pricing);
    const [kind, setKind] = useState('all');
    const [visibility, setVisibility] = useState('all');
    const all = entries.filter((item) =>
        pricing ? item.kind === 'offer' : item.kind !== 'offer',
    );
    const entry = all.find((item) => item.id === id);
    const creating = pricing
        ? id === 'new-offer'
        : id === 'new-work' || id === 'new-article';
    const newKind = pricing ? 'offer' : id === 'new-work' ? 'work' : 'article';
    if (id && (entry || creating))
        return (
            <Editor
                key={id + '-' + member}
                {...props}
                id={id}
                item={entry}
                kind={entry?.kind ?? newKind}
            />
        );
    const typeFilter = pricing ? 'all' : kind;
    const filtered = all.filter((item) => {
        const words = [
            names[item.kind],
            t(names[item.kind]),
            item.draft.en.title,
            item.draft.fr.title,
            item.draft.en.summary,
            item.draft.fr.summary,
            ...(pricing
                ? languages.flatMap((lang) => [
                      item.draft[lang].body,
                      ...scopeFields.map(({ key }) => item.draft[lang][key]),
                  ])
                : []),
            item.id,
        ]
            .join(' ')
            .toLocaleLowerCase();
        return (
            (typeFilter === 'all' ||
                typeFilter === item.kind ||
                (typeFilter === 'page' &&
                    ['home', 'story'].includes(item.kind))) &&
            (visibility === 'all' ||
                (visibility === 'live'
                    ? !!item.published
                    : status(item) !== 'Published')) &&
            words.includes(query.trim().toLocaleLowerCase())
        );
    });
    const clear = () => {
        setVisibility('all');
        setQuery('');
        setKind('all');
    };
    return (
        <section
            className="cms-area"
            aria-label={t(pricing ? 'Offers' : 'Content manager')}
        >
            <div className="cms-head">
                <div>
                    <p className="cms-summary">
                        <Globe2 size={17} />
                        <span>
                            <b>{all.filter((item) => item.published).length}</b>{' '}
                            {t('Live on site')}
                        </span>
                        <span>
                            <b>
                                {
                                    all.filter(
                                        (item) => status(item) !== 'Published',
                                    ).length
                                }
                            </b>{' '}
                            {t('With drafts')}
                        </span>
                        <span>
                            {t(
                                pricing
                                    ? 'Illustrative prices in FCFA'
                                    : 'English & French',
                            )}
                        </span>
                        <HelpTip
                            label={t('Publishing help')}
                            ariaLabel={t('Publishing help')}
                        >
                            {t(
                                'Save a draft to keep changes private. Publish to replace the version visitors see in both languages.',
                            )}
                        </HelpTip>
                    </p>
                </div>
                <div className="cms-actions">
                    {pricing ? (
                        <>
                            <button
                                type="button"
                                className="cms-button cms-primary"
                                onClick={() => go('offers', 'new-offer')}
                            >
                                <Plus size={17} />
                                {readCopy(keyFor(member, 'new-offer'))
                                    ? t('Resume offer')
                                    : t('New offer')}
                            </button>
                            <a
                                href={props.offersUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="cms-button"
                            >
                                <ExternalLink size={16} /> {t('View offers')}
                            </a>
                        </>
                    ) : (
                        <>
                            <button
                                type="button"
                                className="cms-button"
                                onClick={() => go('cms', 'new-work')}
                            >
                                <FolderPlus size={17} />{' '}
                                {readCopy(keyFor(member, 'new-work'))
                                    ? t('Resume showcase')
                                    : t('New showcase')}
                            </button>
                            <button
                                type="button"
                                className="cms-button cms-primary"
                                onClick={() => go('cms', 'new-article')}
                            >
                                <Plus size={18} />{' '}
                                {readCopy(keyFor(member, 'new-article'))
                                    ? t('Resume article')
                                    : t('New article')}
                            </button>
                        </>
                    )}
                </div>
            </div>
            <div
                className={
                    'cms-panel cms-index' + (gallery ? ' cms-grid-view' : '')
                }
            >
                <div className="cms-toolbar">
                    <label className="cms-search">
                        <Search size={17} />
                        <input
                            type="search"
                            aria-label={t('Search both languages')}
                            placeholder={t('Search both languages')}
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                        />
                    </label>
                    {!pricing && (
                        <label className="cms-select">
                            <select
                                aria-label={t('Content type')}
                                value={kind}
                                onChange={(event) =>
                                    setKind(event.target.value)
                                }
                            >
                                <option value="all">{t('All content')}</option>
                                <option value="page">{t('Pages')}</option>
                                <option value="service">{t('Services')}</option>
                                <option value="work">{t('Showcases')}</option>
                                <option value="article">{t('Articles')}</option>
                            </select>
                            <ChevronDown size={16} />
                        </label>
                    )}
                    <label className="cms-select">
                        <select
                            aria-label={t('Publication status')}
                            value={visibility}
                            onChange={(event) =>
                                setVisibility(event.target.value)
                            }
                        >
                            <option value="all">{t('All statuses')}</option>
                            <option value="live">{t('Live on site')}</option>
                            <option value="draft">{t('With drafts')}</option>
                        </select>
                        <ChevronDown size={16} />
                    </label>
                    <div
                        className="cms-view"
                        role="group"
                        aria-label={t('Layout')}
                    >
                        <button
                            type="button"
                            title={t('List view')}
                            aria-label={t('List view')}
                            aria-pressed={!gallery}
                            onClick={() => setGallery(false)}
                        >
                            <Rows3 size={17} />
                        </button>
                        <button
                            type="button"
                            title={t('Gallery view')}
                            aria-label={t('Gallery view')}
                            aria-pressed={gallery}
                            onClick={() => setGallery(true)}
                        >
                            <LayoutGrid size={17} />
                        </button>
                    </div>
                </div>
                <div className="cms-row cms-row-head" aria-hidden="true">
                    <span>{t(pricing ? 'Offer' : 'Title')}</span>
                    <span>{t(pricing ? 'Starting price' : 'Type')}</span>
                    <span>{t('Status')}</span>
                    <span>{t('Last edited')}</span>
                    <span></span>
                </div>
                <div className="cms-records">
                    {filtered.map((item) => {
                        const working = readCopy(keyFor(member, item.id));
                        const live = item.published;
                        const indexCover = pricing
                            ? item.draft.cover?.url || photo(item.draft.image)
                            : '';
                        const primaryTitle =
                            item.draft[primaryLanguage].title.trim();
                        const secondaryTitle =
                            item.draft[secondaryLanguage].title.trim();
                        const displayedLanguage = primaryTitle
                            ? primaryLanguage
                            : secondaryTitle
                              ? secondaryLanguage
                              : primaryLanguage;
                        const alternateLanguage =
                            displayedLanguage === 'fr' ? 'en' : 'fr';
                        const alternateTitle =
                            item.draft[alternateLanguage].title.trim();
                        const summaryLanguage = item.draft[
                            primaryLanguage
                        ].summary.trim()
                            ? primaryLanguage
                            : secondaryLanguage;
                        return (
                            <button
                                className={
                                    'cms-row cms-record' +
                                    (pricing ? ' cms-offer-record' : '')
                                }
                                type="button"
                                key={item.id}
                                onClick={() => go(view, item.id)}
                            >
                                <span className="cms-item">
                                    {pricing ? (
                                        indexCover ? (
                                            <OfferIndexCover
                                                key={indexCover}
                                                src={indexCover}
                                            />
                                        ) : null
                                    ) : (
                                        <img
                                            src={
                                                item.draft.cover?.url ||
                                                photo(item.draft.image)
                                            }
                                            alt=""
                                            width="60"
                                            height="45"
                                            loading="lazy"
                                        />
                                    )}
                                    <span>
                                        <strong lang={displayedLanguage}>
                                            {primaryTitle ||
                                                secondaryTitle ||
                                                t('Untitled')}
                                        </strong>
                                        <small
                                            lang={
                                                alternateTitle
                                                    ? alternateLanguage
                                                    : primaryLanguage
                                            }
                                        >
                                            {alternateTitle ||
                                                t(
                                                    alternateLanguage === 'fr'
                                                        ? 'French title pending'
                                                        : 'English title pending',
                                                )}
                                        </small>
                                        {gallery && (
                                            <span
                                                className="cms-abstract"
                                                lang={summaryLanguage}
                                            >
                                                {
                                                    item.draft[summaryLanguage]
                                                        .summary
                                                }
                                            </span>
                                        )}
                                    </span>
                                </span>
                                <span className="cms-field-type">
                                    {pricing ? (
                                        <>
                                            <strong>
                                                {money(
                                                    formatter,
                                                    item.draft.price,
                                                )}
                                            </strong>
                                            {live &&
                                                live.price !==
                                                    item.draft.price && (
                                                    <small>
                                                        {t('Live on site')} ·{' '}
                                                        {money(
                                                            formatter,
                                                            live.price,
                                                        )}
                                                    </small>
                                                )}
                                        </>
                                    ) : (
                                        t(names[item.kind])
                                    )}
                                </span>
                                <span className="cms-stamp">
                                    <span
                                        className={
                                            'cms-pill ' +
                                            (status(item) === 'Published'
                                                ? 'cms-live'
                                                : '')
                                        }
                                    >
                                        {t(status(item))}
                                    </span>
                                    {working &&
                                        !same(working.content, item.draft) && (
                                            <small>{t('Unsaved edits')}</small>
                                        )}
                                </span>
                                <time dateTime={item.updated}>
                                    {timestamp(formatter, item.updated)}
                                </time>
                                <PencilLine className="cms-pencil" size={17} />
                            </button>
                        );
                    })}
                </div>
                {filtered.length === 0 ? (
                    <div className="cms-empty">
                        <Search size={24} />
                        <strong>{t('No matching content')}</strong>
                        <button
                            type="button"
                            className="cms-link"
                            onClick={clear}
                        >
                            {t('Clear filters')}
                        </button>
                    </div>
                ) : (
                    <div className="cms-count" aria-live="polite">
                        {t(':shown of :total items', {
                            shown: formatter.number(filtered.length),
                            total: formatter.number(all.length),
                        })}
                    </div>
                )}
            </div>
        </section>
    );
}

function jumpToSection(
    frame: HTMLIFrameElement | null,
    section: 'hero' | 'story',
) {
    const doc = frame?.contentDocument;
    const viewport = doc?.defaultView;
    const target = doc?.querySelector(
        section === 'story' ? '#story' : '.fr-cover',
    );
    if (!doc || !viewport || !target) return;
    // Keep the preview toolbar in place while moving inside the public page.
    const inset =
        parseFloat(
            viewport.getComputedStyle(doc.documentElement).scrollPaddingTop,
        ) || 0;
    viewport.scrollTo({
        top: target.getBoundingClientRect().top + viewport.scrollY - inset,
    });
}

// The prototype posted the draft into its own public page. The Laravel public
// renderer shows published revisions only, so this frame shows the live page.
function HomepageProof({
    url,
    kind,
    narrow,
}: {
    url: string;
    kind: 'home' | 'story';
    narrow: boolean;
}) {
    const { t } = useT();
    const [loaded, setLoaded] = useState(false);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        if (loaded) return;
        const timeout = window.setTimeout(() => setFailed(true), 12000);
        return () => window.clearTimeout(timeout);
    }, [loaded]);
    return (
        <div className="cms-proof-site">
            {!loaded && (
                <div className="cms-proof-load" role="status">
                    {failed
                        ? t(
                              'Unable to load this preview. Reopen the preview to retry.',
                          )
                        : t('Preparing preview…')}
                </div>
            )}
            <iframe
                title={t('Homepage canvas')}
                src={url}
                className={narrow ? 'cms-phone' : ''}
                data-ready={loaded}
                onLoad={(event) => {
                    const el = event.currentTarget;
                    setLoaded(true);
                    if (kind === 'story')
                        requestAnimationFrame(() => jumpToSection(el, 'story'));
                }}
            />
        </div>
    );
}

function usePreviewText(lang: Lang) {
    const { t } = useT();
    const { cmsPreviewTranslations } = usePage<{
        cmsPreviewTranslations?: Record<Lang, Record<string, string>>;
    }>().props;
    return (key: string) => cmsPreviewTranslations?.[lang]?.[key] ?? t(key);
}

function ArticleProof({ content, lang }: { content: Content; lang: Lang }) {
    const previewT = usePreviewText(lang);
    const text = content[lang];
    return (
        <article className="cms-reading" lang={lang}>
            <header>
                <Glyph name={content.icon || 'journal'} size={20} />
                {previewT('Studio journal')}
            </header>
            <h3>{text.title || previewT('Untitled')}</h3>
            <p>{text.summary}</p>
            <img src={content.cover?.url || photo(content.image)} alt="" />
            <RichText value={text.body} />
        </article>
    );
}

function Editor({
    item,
    kind,
    member,
    go,
    id,
    entries,
    view,
    onSave,
    liveUrl,
    homeUrl,
    proofHomeUrl,
    canPublish = true,
    offerEditor: OfferEditor,
}: PanelProps & { id: string; item?: Entry; kind: EntryKind }) {
    const { t, locale } = useT();
    const formatter = useFormat();
    const key = keyFor(member, id);
    const stored: Content =
        item?.draft ??
        (kind === 'offer'
            ? { ...empty, service: 'identity', icon: 'compass' }
            : kind === 'work'
              ? { ...empty, category: 'identity', icon: 'briefcase' }
              : empty);
    const [initial] = useState(() => readCopy(key));
    const [draft, setDraft] = useState(initial?.content ?? stored);
    const [base, setBase] = useState(initial?.base ?? item?.updated ?? '');
    const [seen, setSeen] = useState(item?.updated ?? '');
    // After our own save the server sends the record back: follow it.
    if ((item?.updated ?? '') !== seen) {
        setSeen(item?.updated ?? '');
        if (same(item?.draft ?? null, draft)) setBase(item?.updated ?? '');
    }
    const initialLang: Lang = locale === 'fr' ? 'fr' : 'en';
    const [lang, setLang] = useState<Lang>(initialLang);
    const [previewLang, setPreviewLang] = useState<Lang>(initialLang);
    const shownLang = view === 'cms' ? previewLang : lang;
    const previewT = usePreviewText(shownLang);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [storageError, setStorageError] = useState(false);
    const [compare, setCompare] = useState(false);
    const [askHide, setAskHide] = useState(false);
    const [askDiscard, setAskDiscard] = useState(false);
    const [restore, setRestore] = useState<Content | null>(null);
    const [expanded, setExpanded] = useState(false);
    const tabbed = kind === 'home' || kind === 'story' || kind === 'article';
    const premium = view === 'cms';
    const [tab, setTab] = useState(0);
    const [narrow, setNarrow] = useState(
        () => window.matchMedia('(max-width: 700px)').matches,
    );
    const tabPanel = (index: number) =>
        tabbed
            ? {
                  id: premium ? undefined : 'cms-panel-' + index,
                  role: premium ? undefined : 'tabpanel',
                  'aria-labelledby': premium ? undefined : 'cms-tab-' + index,
                  hidden: tab !== index,
              }
            : {};
    const form = useRef<HTMLDivElement>(null);
    const preview = useRef<HTMLElement>(null);
    const changed = !same(stored, draft);
    const stale = base !== (item?.updated ?? '') && changed && !saving;
    const live = item?.published;
    const copy = draft[lang];
    const canHide = ['article', 'work', 'offer'].includes(kind);
    const linked = ['article', 'work', 'offer'].includes(kind);
    const bodyTitle = t(
        kind === 'offer'
            ? 'Included items, one per line'
            : kind === 'article'
              ? 'Article text'
              : kind === 'work'
                ? 'Project details'
                : 'Body text',
    );
    const liveDraft = !!live && same(live, draft) && !changed;
    const editTitles = {
        service: 'Edit service',
        offer: 'Edit offer',
        work: 'Edit showcase',
        article: 'Edit article',
    };
    const newTitles = {
        service: 'New service',
        offer: 'New offer',
        work: 'New showcase',
        article: 'New article',
    };
    const title =
        kind === 'home'
            ? t('Homepage')
            : kind === 'story'
              ? t('Our story')
              : item
                ? t(editTitles[kind])
                : t(newTitles[kind]);
    const change = (value: Content, revision = base) => {
        setError('');
        setRestore(null);
        setDraft(value);
        setCompare(false);
        setStorageError(
            !remember(
                key,
                same(value, stored) ? null : { base: revision, content: value },
            ),
        );
    };
    const edit = (field: keyof Copy, value: string) =>
        change({ ...draft, [lang]: { ...copy, [field]: value } });
    const discard = () => {
        setBase(item?.updated ?? '');
        change(stored);
        if (tab === 2) setTab(0);
        setAskDiscard(false);
    };
    const warn = (message: string, field: string, language?: Lang) => {
        if (language) setLang(language);
        if (tabbed) setTab(0);
        setError(message);
        requestAnimationFrame(() => {
            const selector =
                tabbed && field === 'body'
                    ? '.re-pad, .re-code textarea'
                    : '[name="' + field + '"]';
            form.current?.querySelector<HTMLElement>(selector)?.focus();
        });
    };
    async function save(action: 'draft' | 'publish' | 'hide') {
        if (saving || stale) return;
        setError('');
        if (action === 'publish') {
            for (const locale of languages) {
                for (const field of ['title', 'summary', 'body'] as const) {
                    if (
                        field === 'body' &&
                        !['article', 'offer', 'work'].includes(kind)
                    )
                        continue;
                    if (!draft[locale][field].trim())
                        return warn(
                            t(
                                'Complete the :field in :language before publishing.',
                                {
                                    field:
                                        field === 'body'
                                            ? bodyTitle
                                            : t(
                                                  field === 'title'
                                                      ? 'Title'
                                                      : 'Summary',
                                              ),
                                    language: t(languageNames[locale]),
                                },
                            ),
                            field,
                            locale,
                        );
                }
            }
            if (
                kind === 'offer' &&
                (!Number.isSafeInteger(draft.price) || draft.price < 1)
            )
                return warn(t('Enter a starting fee in whole FCFA.'), 'price');
        }
        if (
            action === 'draft' &&
            !Object.values(draft.en).some((x) => x.trim()) &&
            !Object.values(draft.fr).some((x) => x.trim())
        )
            return warn(
                t('Write a title, summary or description first.'),
                'title',
            );
        const outcome = await (async () => {
            setSaving(true);
            setAskHide(false);
            setRestore(null);
            try {
                return await onSave({
                    id: item?.id,
                    kind,
                    content: draft,
                    action,
                });
            } catch {
                setError(
                    t(
                        'The save did not finish. Keep this page open and try again.',
                    ),
                );
                return null;
            } finally {
                setSaving(false);
            }
        })();
        if (outcome === null) return;
        if (outcome) {
            remember(key, null);
            setCompare(false);
        } else
            setError(
                t(
                    'This change could not be saved. Your editing copy is still available.',
                ),
            );
    }
    if (kind === 'offer' && OfferEditor) {
        return (
            <OfferEditor
                item={item}
                draft={draft}
                language={lang}
                setLanguage={setLang}
                change={change}
                edit={edit}
                changed={changed}
                stale={stale}
                saving={saving}
                canManage={canPublish}
                liveDraft={liveDraft}
                compare={compare}
                setCompare={setCompare}
                error={error}
                storageError={storageError}
                save={save}
                discard={discard}
                keepEdits={() => {
                    setBase(item?.updated ?? '');
                    change(draft, item?.updated ?? '');
                }}
                goBack={() => go(view)}
                liveUrl={(language) =>
                    live && item ? liveUrl(item, language) || null : null
                }
                formRef={form}
            />
        );
    }
    const nativeKind = kind === 'home' || kind === 'story';
    const proofDestination =
        nativeKind && premium ? proofHomeUrl?.(shownLang) || '' : '';
    const liveDestination = item && live ? liveUrl(item, shownLang) : '';
    const liveAvailable = Boolean(liveDestination && liveDestination !== '#');
    const draftAvailable = !nativeKind || !!proofDestination;
    const showingLive = liveAvailable && (compare || !draftAvailable);
    const selected = showingLive && live ? live : draft;
    const text = selected[shownLang];
    const localeOptions = languages.map((locale) => ({
        code: locale,
        label: t(languageNames[locale]) + ' (' + locale.toUpperCase() + ')',
        status: cmsLocaleStatus(draft, live, locale),
    }));
    const languageTabs = (
        <CmsLocalePicker
            value={lang}
            locales={localeOptions}
            onChange={setLang}
            label={t('Editing language')}
            disabled={saving}
            showSummary={premium}
            progress={
                premium
                    ? {
                          completed: languages.filter((locale) =>
                              cmsCopyComplete(draft[locale], kind),
                          ).length,
                          total: languages.length,
                      }
                    : undefined
            }
        />
    );
    const previewLocalePicker = (
        <CmsLocalePicker
            value={shownLang}
            locales={localeOptions.map(({ code, label }) => ({ code, label }))}
            onChange={premium ? setPreviewLang : setLang}
            label={t('Preview language')}
        />
    );
    const publishActions = (
        <div className="cms-actions">
            <button
                type="button"
                className="cms-button"
                disabled={saving || !changed || stale}
                onClick={() => save('draft')}
            >
                <Save size={16} /> {t('Save draft')}
            </button>
            <button
                type="button"
                className="cms-button cms-primary"
                disabled={saving || liveDraft || stale || !canPublish}
                title={
                    canPublish ? undefined : t('You need publishing permission')
                }
                onClick={() => save('publish')}
            >
                <Globe2 size={16} /> {t('Publish')}
            </button>
        </div>
    );
    const previewSource = (
        <div
            className="cms-versions"
            role="group"
            aria-label={t('Preview source')}
        >
            <button
                type="button"
                aria-pressed={!showingLive && draftAvailable}
                disabled={!draftAvailable}
                onClick={() => setCompare(false)}
            >
                {t('Draft')}
            </button>
            <button
                type="button"
                aria-pressed={showingLive}
                disabled={!liveAvailable}
                onClick={() => setCompare(true)}
            >
                {t('Live')}
            </button>
        </div>
    );
    const previewControls = tabbed && tab === 2 && (
        <div className="cms-proof-controls">
            <div
                className="cms-versions"
                role="group"
                aria-label={t('Preview device')}
            >
                <button
                    type="button"
                    aria-label={t('Desktop')}
                    aria-pressed={!narrow}
                    onClick={() => setNarrow(false)}
                >
                    <Monitor size={16} />
                    <span>{t('Desktop')}</span>
                </button>
                <button
                    type="button"
                    aria-label={t('Phone')}
                    aria-pressed={narrow}
                    onClick={() => setNarrow(true)}
                >
                    <Smartphone size={16} />
                    <span>{t('Phone')}</span>
                </button>
            </div>
            {previewSource}
            <span className="cms-note">
                {t(
                    showingLive
                        ? nativeKind
                            ? 'Published website'
                            : 'Published copy'
                        : draftAvailable
                          ? 'Draft · private preview'
                          : 'Preview unavailable',
                )}
            </span>
            {(kind === 'home' ||
                (kind === 'story' && !showingLive && !!proofDestination)) && (
                <div
                    className="cms-jumps"
                    role="group"
                    aria-label={t('Jump to section')}
                >
                    {(['hero', 'story'] as const).map((section) => {
                        const hidden = false;
                        return (
                            <button
                                type="button"
                                key={section}
                                disabled={hidden}
                                title={
                                    hidden
                                        ? t('Section hidden in Page builder')
                                        : undefined
                                }
                                onClick={() =>
                                    jumpToSection(
                                        preview.current?.querySelector(
                                            'iframe',
                                        ) ?? null,
                                        section,
                                    )
                                }
                            >
                                {t(section === 'hero' ? 'Hero' : 'Our story')}
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
    return (
        <section
            className={
                'cms-area cms-editor' +
                (tabbed ? ' cms-tabbed' : '') +
                (premium ? ' cms-wb-editor' : '')
            }
        >
            {premium && <h1 className="sr-only">{t('Website CMS')}</h1>}
            <div className="cms-head">
                <div className="cms-title">
                    <div className="cms-breadcrumb">
                        <button
                            type="button"
                            className="cms-link"
                            disabled={saving}
                            onClick={() => go(view)}
                            aria-label={
                                view === 'offers'
                                    ? t('Offers & pricing')
                                    : t('Website content')
                            }
                        >
                            {premium ? (
                                <ArrowLeft size={17} aria-hidden="true" />
                            ) : (
                                <Files
                                    size={16}
                                    className="cms-short"
                                    aria-hidden="true"
                                />
                            )}
                            {!premium && (
                                <span className="cms-long">
                                    {t('Offers & pricing')}
                                </span>
                            )}
                        </button>
                        {!premium && <span aria-hidden="true">/</span>}
                        <h2
                            lang={
                                premium && copy.title.trim() ? lang : undefined
                            }
                        >
                            {premium && copy.title.trim() ? copy.title : title}
                        </h2>
                    </div>
                    <div className="cms-actions">
                        {item && (
                            <span
                                className={
                                    'cms-pill ' +
                                    (status(item) === 'Published'
                                        ? 'cms-live'
                                        : '')
                                }
                            >
                                {t(status(item))}
                            </span>
                        )}
                        <span
                            className={
                                'cms-note ' +
                                (changed ? 'cms-unsaved' : 'cms-saved')
                            }
                        >
                            {changed
                                ? t('Unsaved changes')
                                : item
                                  ? t('Saved :date', {
                                        date: timestamp(
                                            formatter,
                                            item.updated,
                                        ),
                                    })
                                  : t('Unpublished')}
                        </span>
                        <HelpTip label={t('Draft and publication help')}>
                            {item && (
                                <>
                                    {t('Last saved')}{' '}
                                    {timestamp(formatter, item.updated)}.{' '}
                                </>
                            )}
                            {t(
                                'Edits stay in this tab until you save a shared draft. Publishing updates both languages and archives the previous version.',
                            )}
                        </HelpTip>
                    </div>
                </div>
                {tabbed && !premium && (
                    <div className="cms-workbar">
                        <EditorTabs
                            id="cms"
                            tabs={['Content', 'Design', 'Preview']}
                            labels={[t('Content'), t('Design'), t('Preview')]}
                            active={tab}
                            onChange={setTab}
                        />
                        {languageTabs}
                    </div>
                )}
                <div className="cms-actions">
                    {live &&
                        item &&
                        liveUrl(
                            item,
                            premium && tab === 2 ? shownLang : lang,
                        ) &&
                        liveUrl(
                            item,
                            premium && tab === 2 ? shownLang : lang,
                        ) !== '#' && (
                            <a
                                href={liveUrl(
                                    item,
                                    premium && tab === 2 ? shownLang : lang,
                                )}
                                target="_blank"
                                rel="noreferrer"
                                className="cms-button"
                                aria-label={t('View live')}
                            >
                                <ExternalLink size={16} />
                                <span className="cms-long">
                                    {t('View live')}
                                </span>
                            </a>
                        )}
                    {premium && publishActions}
                    {!tabbed && (
                        <button
                            type="button"
                            className="cms-button cms-mobile-preview"
                            onClick={() =>
                                preview.current?.scrollIntoView({
                                    block: 'start',
                                })
                            }
                        >
                            <Eye size={16} /> {t('Preview')}
                        </button>
                    )}
                </div>
            </div>
            <div
                className={
                    premium && tabbed ? 'ew-tab-frame cms-wb-editor-frame' : ''
                }
            >
                {premium && tabbed && (
                    <>
                        <TabList
                            id="cms"
                            label={t('Editor sections')}
                            attached
                            className="cms-wb-editor-tabs"
                            items={[
                                {
                                    id: '0',
                                    label: t('Content'),
                                    icon: FilePenLine,
                                    panelId: 'cms-panel-0',
                                },
                                {
                                    id: '1',
                                    label: t('Design'),
                                    icon: SlidersHorizontal,
                                    panelId: 'cms-panel-1',
                                },
                                {
                                    id: '2',
                                    label: t('Preview'),
                                    icon: Eye,
                                    panelId: 'cms-panel-2',
                                },
                            ]}
                            value={String(tab)}
                            onChange={(next) => setTab(Number(next))}
                        />
                        <div className="cms-wb-editor-locale">
                            {tab === 2 ? (
                                <span className="cms-preview-language">
                                    <span>{t('Preview language')}</span>
                                    {previewLocalePicker}
                                </span>
                            ) : (
                                languageTabs
                            )}
                        </div>
                    </>
                )}
                <div
                    className={
                        'cms-editor-grid' +
                        (premium && tabbed && tab === 0
                            ? ' cms-wb-content-grid'
                            : '')
                    }
                    {...(premium && tabbed
                        ? {
                              id: 'cms-panel-' + tab,
                              role: 'tabpanel',
                              'aria-labelledby': 'cms-tab-' + tab,
                          }
                        : {})}
                >
                    <div
                        className="cms-edit-body"
                        ref={form}
                        hidden={tabbed && tab === 2}
                    >
                        <fieldset
                            {...tabPanel(0)}
                            disabled={saving}
                            className="cms-panel cms-section"
                        >
                            {!tabbed && languageTabs}
                            <div className="cms-copy-fields">
                                <label>
                                    {t('Title')}
                                    <input
                                        lang={lang}
                                        name="title"
                                        value={copy.title}
                                        onChange={(ev) =>
                                            edit('title', ev.target.value)
                                        }
                                        placeholder={t('Write a title')}
                                    />
                                </label>
                                <label>
                                    {t('Summary')}
                                    <textarea
                                        lang={lang}
                                        name="summary"
                                        rows={3}
                                        value={copy.summary}
                                        onChange={(ev) =>
                                            edit('summary', ev.target.value)
                                        }
                                        placeholder={t('Introduce the subject')}
                                    />
                                </label>
                            </div>
                            {kind === 'service' && (
                                <fieldset className="cms-scope-fields">
                                    <legend>
                                        {t('Homepage service presentation')}
                                    </legend>
                                    {(
                                        [
                                            [
                                                'promotionHeadline',
                                                'Slideshow heading',
                                                160,
                                            ],
                                            [
                                                'promotionAction',
                                                'Service link label',
                                                80,
                                            ],
                                            [
                                                'promotionDescription',
                                                'Service link description',
                                                160,
                                            ],
                                            [
                                                'promotionExample',
                                                'Example heading',
                                                160,
                                            ],
                                            [
                                                'promotionCaption',
                                                'Example caption',
                                                500,
                                            ],
                                        ] as const
                                    ).map(([field, label, limit]) => (
                                        <label key={field}>
                                            {t(label)}
                                            <textarea
                                                name={field}
                                                aria-label={t(label)}
                                                lang={lang}
                                                rows={
                                                    field === 'promotionCaption'
                                                        ? 3
                                                        : 1
                                                }
                                                maxLength={limit}
                                                value={copy[field] ?? ''}
                                                onChange={(event) =>
                                                    edit(
                                                        field,
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    ))}
                                </fieldset>
                            )}
                            {tabbed ? (
                                <RichEditor
                                    key={lang}
                                    label={t(
                                        kind === 'home'
                                            ? 'Story caption'
                                            : kind === 'story'
                                              ? 'Story text'
                                              : 'Article text',
                                    )}
                                    value={copy.body}
                                    onChange={(body) => edit('body', body)}
                                    maxLength={18000}
                                />
                            ) : (
                                <label>
                                    {bodyTitle}
                                    <textarea
                                        lang={lang}
                                        name="body"
                                        rows={5}
                                        value={copy.body}
                                        onChange={(ev) =>
                                            edit('body', ev.target.value)
                                        }
                                    />
                                </label>
                            )}
                            {kind === 'home' &&
                                entries.some(
                                    (entry) => entry.kind === 'story',
                                ) && (
                                    <div className="cms-actions">
                                        <button
                                            type="button"
                                            className="cms-link"
                                            onClick={() =>
                                                go(
                                                    'cms',
                                                    entries.find(
                                                        (entry) =>
                                                            entry.kind ===
                                                            'story',
                                                    )?.id,
                                                )
                                            }
                                        >
                                            <FilePenLine size={16} />
                                            {t('Edit the story and photograph')}
                                        </button>
                                        <HelpTip
                                            label={t('Where is the caption?')}
                                        >
                                            {t(
                                                'The title and summary open the homepage. The caption sits underneath the photograph in Our story. Edit the story itself in its own record.',
                                            )}
                                        </HelpTip>
                                    </div>
                                )}
                        </fieldset>
                        <section {...tabPanel(1)} className="cms-design">
                            {premium && tabbed ? (
                                <CmsDesignPanel
                                    item={item}
                                    kind={kind}
                                    lang={lang}
                                    content={draft}
                                    fallback={photo(draft.image)}
                                    disabled={saving}
                                    change={change}
                                />
                            ) : (
                                <fieldset
                                    disabled={saving}
                                    className="cms-panel cms-section"
                                >
                                    {kind === 'home' && (
                                        <fieldset className="ew-hero-options">
                                            <legend>
                                                {t('Homepage hero')}
                                            </legend>
                                            <div className="cms-hero-controls">
                                                <label>
                                                    {t('Presentation')}
                                                    <select
                                                        value={
                                                            draft.heroStyle ??
                                                            'film'
                                                        }
                                                        onChange={(e) =>
                                                            change({
                                                                ...draft,
                                                                heroStyle: e
                                                                    .target
                                                                    .value as Content['heroStyle'],
                                                            })
                                                        }
                                                    >
                                                        <option value="film">
                                                            {t(
                                                                'Studio film · full width',
                                                            )}
                                                        </option>
                                                        <option value="gallery">
                                                            {t(
                                                                'Slideshow · full width',
                                                            )}
                                                        </option>
                                                        <option value="cover">
                                                            {t(
                                                                'Still image · full width',
                                                            )}
                                                        </option>
                                                        <option value="split">
                                                            {t(
                                                                'Editorial slideshow · split in light mode',
                                                            )}
                                                        </option>
                                                    </select>
                                                </label>
                                                {draft.heroStyle !==
                                                    'split' && (
                                                    <label>
                                                        {t('Text backdrop')} ·{' '}
                                                        {draft.heroShade ?? 64}%
                                                        <input
                                                            type="range"
                                                            min="30"
                                                            max="85"
                                                            value={
                                                                draft.heroShade ??
                                                                64
                                                            }
                                                            onChange={(e) =>
                                                                change({
                                                                    ...draft,
                                                                    heroShade:
                                                                        +e
                                                                            .target
                                                                            .value,
                                                                })
                                                            }
                                                        />
                                                    </label>
                                                )}
                                                <HelpTip
                                                    label={t('Choosing a hero')}
                                                >
                                                    {t(
                                                        'The film loops silently and respects reduced motion. For the other layouts, select an opening photograph below. The slideshow also includes published services.',
                                                    )}
                                                </HelpTip>
                                            </div>
                                        </fieldset>
                                    )}

                                    {kind === 'offer' && (
                                        <fieldset
                                            className="cms-scope-fields"
                                            aria-label={t('Client experience')}
                                        >
                                            <legend>
                                                {t('Client experience')}{' '}
                                                <HelpTip
                                                    label={t('Offer details')}
                                                >
                                                    {t(
                                                        'Describe this offer on its own. Leave a field blank to omit that section in the selected language.',
                                                    )}
                                                </HelpTip>
                                            </legend>
                                            {scopeFields.map((field) => (
                                                <label
                                                    key={field.key}
                                                    lang={lang}
                                                >
                                                    <span>
                                                        <Glyph
                                                            name={field.icon}
                                                            size={17}
                                                        />
                                                        {t(field.en)}
                                                    </span>
                                                    <textarea
                                                        name={field.key}
                                                        rows={3}
                                                        maxLength={500}
                                                        placeholder={t(
                                                            field.hint.en,
                                                        )}
                                                        value={
                                                            copy[field.key] ??
                                                            ''
                                                        }
                                                        onChange={(ev) =>
                                                            edit(
                                                                field.key,
                                                                ev.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            ))}
                                        </fieldset>
                                    )}
                                    {['work', 'service'].includes(kind) && (
                                        <div className="cms-actions">
                                            <span>{t('Body formatting')}</span>
                                            <HelpTip
                                                label={t(
                                                    'Body formatting help',
                                                )}
                                            >
                                                {t(
                                                    'Separate paragraphs with a blank line. Start each deliverable with a hyphen and a space.',
                                                )}
                                            </HelpTip>
                                        </div>
                                    )}
                                    {kind === 'work' && (
                                        <label>
                                            {t('Portfolio category')}
                                            <span className="cms-select">
                                                <select
                                                    aria-label={t(
                                                        'Portfolio category',
                                                    )}
                                                    value={
                                                        draft.category ??
                                                        'identity'
                                                    }
                                                    onChange={(e) =>
                                                        change({
                                                            ...draft,
                                                            category: e.target
                                                                .value as Content['category'],
                                                        })
                                                    }
                                                >
                                                    <option value="identity">
                                                        {t('Brand identity')}
                                                    </option>
                                                    <option value="website">
                                                        {t('Websites')}
                                                    </option>
                                                    <option value="technology">
                                                        {t('Software')}
                                                    </option>
                                                    <option value="environment">
                                                        {t('Workspaces')}
                                                    </option>
                                                </select>
                                                <ChevronDown size={16} />
                                            </span>
                                        </label>
                                    )}
                                    {kind === 'offer' && (
                                        <label>
                                            {t('Starting fee in FCFA')}
                                            <input
                                                type="number"
                                                name="price"
                                                min={1}
                                                step={1}
                                                inputMode="numeric"
                                                value={draft.price || ''}
                                                onChange={(ev) =>
                                                    change({
                                                        ...draft,
                                                        price: Number(
                                                            ev.target.value,
                                                        ),
                                                    })
                                                }
                                            />
                                            <small>
                                                {t(
                                                    'Starting fee applies to all languages.',
                                                )}
                                            </small>
                                        </label>
                                    )}
                                    {linked && (
                                        <label>
                                            {t('Related service')}
                                            <span className="cms-select">
                                                <select
                                                    aria-label={t(
                                                        'Related service',
                                                    )}
                                                    value={draft.service}
                                                    onChange={(ev) =>
                                                        change({
                                                            ...draft,
                                                            service: ev.target
                                                                .value as Service,
                                                        })
                                                    }
                                                >
                                                    {Object.entries(
                                                        serviceNames,
                                                    )
                                                        .filter(
                                                            ([id]) =>
                                                                kind !==
                                                                    'offer' ||
                                                                id !== 'unsure',
                                                        )
                                                        .map(
                                                            ([value, name]) => (
                                                                <option
                                                                    value={
                                                                        value
                                                                    }
                                                                    key={value}
                                                                >
                                                                    {t(name)}
                                                                </option>
                                                            ),
                                                        )}
                                                </select>
                                                <ChevronDown size={16} />
                                            </span>
                                        </label>
                                    )}
                                    {kind === 'work' && (
                                        <p className="cms-note">
                                            {t(
                                                'Use a fictional design study. Leave out client names and identifying details.',
                                            )}
                                        </p>
                                    )}
                                    <details className="cms-symbols">
                                        <summary>
                                            <Glyph
                                                name={draft.icon}
                                                size={22}
                                            />
                                            {t('Content icon')}{' '}
                                            <strong>
                                                {draft.icon ?? 'layers'}
                                            </strong>
                                            <ChevronDown size={16} />
                                        </summary>
                                        <div
                                            role="group"
                                            aria-label={t('Select an icon')}
                                        >
                                            {Object.keys(icons).map((name) => (
                                                <button
                                                    key={name}
                                                    type="button"
                                                    aria-label={t(
                                                        'Use icon :name',
                                                        {
                                                            name,
                                                        },
                                                    )}
                                                    title={name}
                                                    aria-pressed={
                                                        draft.icon === name
                                                    }
                                                    onClick={() =>
                                                        change({
                                                            ...draft,
                                                            icon: name,
                                                        })
                                                    }
                                                >
                                                    <Glyph
                                                        name={name}
                                                        size={20}
                                                    />
                                                </button>
                                            ))}
                                        </div>
                                    </details>
                                    <div className="cms-cover-label">
                                        <Images size={17} /> {t('Cover image')}
                                        {kind === 'home' &&
                                            (draft.heroStyle ?? 'film') ===
                                                'film' && (
                                                <HelpTip
                                                    label={t(
                                                        'Film cover image',
                                                    )}
                                                >
                                                    {t(
                                                        'The film uses its first frame as the poster. Your photograph is kept for the slideshow and still layouts.',
                                                    )}
                                                </HelpTip>
                                            )}
                                    </div>
                                    <MediaField
                                        label={t('Choose cover image')}
                                        value={draft.cover ? [draft.cover] : []}
                                        onChange={([cover]) =>
                                            change({
                                                ...draft,
                                                cover: cover ?? null,
                                            })
                                        }
                                    />
                                    <MediaField
                                        label={t('Choose SEO / OG image')}
                                        value={draft.og ? [draft.og] : []}
                                        onChange={([og]) =>
                                            change({ ...draft, og: og ?? null })
                                        }
                                    />
                                </fieldset>
                            )}
                            {!!item?.history.length && (
                                <details className="cms-panel cms-history">
                                    <summary>
                                        <History size={17} />{' '}
                                        {t('Previous versions (:count)', {
                                            count: item.history.length,
                                        })}
                                        <ChevronDown size={17} />
                                    </summary>
                                    <p className="cms-note">
                                        {t(
                                            'Restoring brings a past publication into the editor. Publish to replace the live version.',
                                        )}
                                    </p>
                                    {item.history.map(({ at, content }) => (
                                        <div key={at}>
                                            <span>
                                                <strong>
                                                    {heading(content)}
                                                </strong>
                                                <small>
                                                    {t('Replaced')}{' '}
                                                    {timestamp(formatter, at)}
                                                </small>
                                            </span>
                                            <button
                                                className="cms-button"
                                                type="button"
                                                disabled={saving || stale}
                                                onClick={() => {
                                                    if (changed) {
                                                        setRestore(content);
                                                    } else {
                                                        change(content);
                                                        form.current?.scrollIntoView(
                                                            { block: 'start' },
                                                        );
                                                    }
                                                }}
                                            >
                                                <RotateCcw size={15} />{' '}
                                                {t('Restore')}
                                            </button>
                                        </div>
                                    ))}
                                    {restore && (
                                        <div>
                                            <p>
                                                {t(
                                                    'Replace unsaved edits with this version?',
                                                )}
                                            </p>
                                            <button
                                                type="button"
                                                className="cms-button"
                                                onClick={() => setRestore(null)}
                                            >
                                                {t('Cancel')}
                                            </button>
                                            <button
                                                type="button"
                                                className="cms-button cms-danger"
                                                disabled={stale || saving}
                                                onClick={() => {
                                                    change(restore);
                                                    form.current?.scrollIntoView(
                                                        {
                                                            block: 'start',
                                                        },
                                                    );
                                                }}
                                            >
                                                {t('Replace edits')}
                                            </button>
                                        </div>
                                    )}
                                </details>
                            )}
                            {live && canHide && (
                                <div className="cms-panel cms-unpublish">
                                    {!askHide ? (
                                        <button
                                            type="button"
                                            className="cms-link"
                                            disabled={stale || saving}
                                            onClick={() => setAskHide(true)}
                                        >
                                            {t('Unpublish')}
                                        </button>
                                    ) : (
                                        <>
                                            <p>
                                                {t(
                                                    'Remove this content from the site and keep your edits as a draft?',
                                                )}
                                            </p>
                                            <div className="cms-actions">
                                                <button
                                                    type="button"
                                                    className="cms-button"
                                                    onClick={() =>
                                                        setAskHide(false)
                                                    }
                                                >
                                                    {t('Cancel')}
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={
                                                        saving ||
                                                        stale ||
                                                        !canPublish
                                                    }
                                                    className="cms-button cms-danger"
                                                    onClick={() => save('hide')}
                                                >
                                                    {t('Confirm unpublish')}
                                                </button>
                                            </div>
                                        </>
                                    )}
                                </div>
                            )}
                        </section>
                    </div>
                    {premium && tabbed && tab === 0 && (
                        <CmsContentInspector
                            item={item}
                            content={draft}
                            kind={kind}
                            coverUrl={draft.cover?.url || photo(draft.image)}
                            changeTab={setTab}
                        />
                    )}
                    <aside
                        {...tabPanel(2)}
                        className={
                            tabbed ? 'cms-stage' : 'cms-panel cms-preview'
                        }
                        ref={preview}
                        aria-label={tabbed ? undefined : t('Content preview')}
                    >
                        {!tabbed && (
                            <div className="cms-preview-heading">
                                <strong>
                                    <Eye size={17} />{' '}
                                    {t('Preview · :language', {
                                        language: shownLang.toUpperCase(),
                                    })}
                                </strong>
                                {premium && previewLocalePicker}
                                {previewSource}
                            </div>
                        )}
                        {tabbed ? (
                            tab === 2 && (
                                <PreviewFrame
                                    toolbar={previewControls}
                                    label={
                                        kind === 'article'
                                            ? t('Article preview')
                                            : t('Homepage preview')
                                    }
                                    storageKey={
                                        kind === 'article'
                                            ? 'cms-article'
                                            : 'cms-home'
                                    }
                                    pageWidth={
                                        narrow
                                            ? 390
                                            : kind === 'article'
                                              ? 850
                                              : 1366
                                    }
                                >
                                    {kind === 'article' ? (
                                        <ArticleProof
                                            content={selected}
                                            lang={shownLang}
                                        />
                                    ) : premium ? (
                                        <CmsNativePreview
                                            key={shownLang + '-' + showingLive}
                                            url={
                                                showingLive
                                                    ? liveDestination
                                                    : proofDestination
                                            }
                                            kind={
                                                kind === 'story'
                                                    ? 'story'
                                                    : 'home'
                                            }
                                            narrow={narrow}
                                            draft={
                                                showingLive
                                                    ? undefined
                                                    : draftAvailable
                                                      ? draft
                                                      : undefined
                                            }
                                        />
                                    ) : (
                                        <HomepageProof
                                            key={shownLang + '-' + compare}
                                            url={
                                                item && kind === 'story'
                                                    ? liveUrl(item, shownLang)
                                                    : homeUrl(shownLang)
                                            }
                                            kind={
                                                kind === 'story'
                                                    ? 'story'
                                                    : 'home'
                                            }
                                            narrow={narrow}
                                        />
                                    )}
                                </PreviewFrame>
                            )
                        ) : (
                            <>
                                <div
                                    className={
                                        'cms-sheet' +
                                        (kind === 'offer'
                                            ? ' cms-offer-sheet'
                                            : '')
                                    }
                                >
                                    <img
                                        src={
                                            selected.cover?.url ||
                                            photo(selected.image)
                                        }
                                        alt=""
                                    />
                                    <article lang={shownLang}>
                                        <Glyph
                                            name={selected.icon}
                                            size={24}
                                            className="cms-sample-glyph"
                                        />
                                        <h3>
                                            {text.title || previewT('Untitled')}
                                        </h3>
                                        <p>{text.summary}</p>
                                        {kind === 'offer' ? (
                                            <>
                                                <dl className="cms-scope-preview">
                                                    {scopeFields.map(
                                                        (field) =>
                                                            text[
                                                                field.key
                                                            ]?.trim() && (
                                                                <div
                                                                    key={
                                                                        field.key
                                                                    }
                                                                >
                                                                    <dt>
                                                                        <Glyph
                                                                            name={
                                                                                field.icon
                                                                            }
                                                                            size={
                                                                                17
                                                                            }
                                                                        />
                                                                        {previewT(
                                                                            field.en,
                                                                        )}
                                                                    </dt>
                                                                    <dd>
                                                                        {
                                                                            text[
                                                                                field
                                                                                    .key
                                                                            ]
                                                                        }
                                                                    </dd>
                                                                </div>
                                                            ),
                                                    )}
                                                </dl>
                                                {text.body.trim() && (
                                                    <details
                                                        className="cms-inclusions"
                                                        open={
                                                            !scopeFields.some(
                                                                ({ key }) =>
                                                                    text[
                                                                        key
                                                                    ]?.trim(),
                                                            )
                                                        }
                                                    >
                                                        <summary>
                                                            {previewT(
                                                                'Full list of inclusions',
                                                            )}
                                                        </summary>
                                                        <ul>
                                                            {text.body
                                                                .split('\n')
                                                                .filter(
                                                                    (line) =>
                                                                        line.trim(),
                                                                )
                                                                .map(
                                                                    (
                                                                        value,
                                                                        i,
                                                                    ) => (
                                                                        <li
                                                                            key={
                                                                                i
                                                                            }
                                                                        >
                                                                            {
                                                                                value
                                                                            }
                                                                        </li>
                                                                    ),
                                                                )}
                                                        </ul>
                                                    </details>
                                                )}
                                                {selected.price > 0 && (
                                                    <strong className="cms-fee">
                                                        {previewT(
                                                            'Indicative starting price',
                                                        )}{' '}
                                                        ·{' '}
                                                        {money(
                                                            formatter,
                                                            selected.price,
                                                        )}
                                                    </strong>
                                                )}
                                            </>
                                        ) : (
                                            <p
                                                className={
                                                    expanded ||
                                                    text.body.length <= 230
                                                        ? ''
                                                        : 'cms-collapsed'
                                                }
                                            >
                                                {text.body}
                                            </p>
                                        )}
                                    </article>
                                    {kind !== 'offer' &&
                                        text.body.length > 230 && (
                                            <button
                                                type="button"
                                                className="cms-link"
                                                onClick={() =>
                                                    setExpanded(!expanded)
                                                }
                                            >
                                                {expanded
                                                    ? t('Show less')
                                                    : t('Read full text')}
                                            </button>
                                        )}
                                </div>
                                <button
                                    type="button"
                                    className="cms-link cms-mobile-preview"
                                    onClick={() =>
                                        form.current?.scrollIntoView({
                                            block: 'start',
                                        })
                                    }
                                >
                                    <FilePenLine size={16} />{' '}
                                    {t('Back to editing')}
                                </button>
                            </>
                        )}
                    </aside>
                </div>
            </div>
            <div
                hidden={
                    premium &&
                    !(changed || stale || storageError || error || saving)
                }
                className={
                    'cms-panel cms-savebar' +
                    (tabbed && tab === 2 ? ' cms-after-preview' : '')
                }
            >
                {stale && (
                    <div className="cms-alert" role="alert">
                        {t('The saved version changed while you were editing.')}{' '}
                        <button
                            type="button"
                            className="cms-link"
                            onClick={discard}
                        >
                            {t('Load saved version')}
                        </button>{' '}
                        {t('or')}{' '}
                        <button
                            type="button"
                            className="cms-link"
                            onClick={() => {
                                setBase(item?.updated ?? '');
                                change(draft, item?.updated ?? '');
                            }}
                        >
                            {t('Keep my edits')}
                        </button>
                        .
                    </div>
                )}
                {storageError && (
                    <div className="cms-alert" role="alert">
                        {t(
                            'This tab cannot store edits. Save before leaving this page.',
                        )}
                    </div>
                )}
                {error && (
                    <div className="cms-alert" role="alert">
                        {error}
                    </div>
                )}
                {askDiscard && changed ? (
                    <div className="cms-actions">
                        <span>{t('Discard unsaved changes?')}</span>
                        <button
                            type="button"
                            className="cms-button"
                            onClick={() => setAskDiscard(false)}
                        >
                            {t('Cancel')}
                        </button>
                        <button
                            type="button"
                            className="cms-button cms-danger"
                            onClick={discard}
                        >
                            {t('Discard edits')}
                        </button>
                    </div>
                ) : (
                    <div className="cms-save-actions">
                        {changed ? (
                            <button
                                type="button"
                                disabled={saving}
                                className="cms-link"
                                onClick={() => setAskDiscard(true)}
                            >
                                <Undo2 size={16} /> {t('Discard edits')}
                            </button>
                        ) : (
                            <span className="cms-note cms-save-status">
                                {saving ? (
                                    <Clock3 size={16} />
                                ) : (
                                    <BookOpenText size={16} />
                                )}
                                {saving ? t('Saving…') : t('English & French')}
                            </span>
                        )}
                        {!premium && publishActions}
                    </div>
                )}
            </div>
        </section>
    );
}
