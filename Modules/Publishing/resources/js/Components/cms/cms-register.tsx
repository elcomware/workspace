import { useEffect, useRef, useState } from 'react';
import {
    BookOpenText,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    FileText,
    FolderPlus,
    Globe2,
    Images,
    Layers,
    LayoutGrid,
    PencilLine,
    Plus,
    Rows3,
    Search,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { CmsLocalePicker } from '@/components/design-system/CmsLocalePicker';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    keyFor,
    names,
    photo,
    readCopy,
    same,
    status,
    type CmsProps,
} from '@/components/design-system/CMS';
import {
    CMS_LANGUAGES,
    CMS_LANGUAGE_NAMES,
    cmsCopyComplete,
    cmsCopyPresent,
    cmsEntryLocaleStatus,
} from '@/components/design-system/cms-locales';
import type {
    Entry,
    EntryKind,
    Lang,
} from '@/components/design-system/cmsModel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

const typeChoices = ['page', 'service', 'work', 'article'] as const;
const typeLabels = {
    page: 'Pages',
    service: 'Services',
    work: 'Showcases',
    article: 'Articles',
};
const matchesType = (kind: EntryKind, type: string) =>
    type === 'all' ||
    kind === type ||
    (type === 'page' && (kind === 'home' || kind === 'story'));
const kindIcons = {
    home: Globe2,
    story: FileText,
    service: Layers,
    work: Images,
    article: BookOpenText,
    offer: Layers,
};
const localeLabels = {
    published: 'Published',
    draft: 'Draft',
    missing: 'Translation pending',
} as const;

type RegisterContext = {
    query: string;
    kind: string;
    visibility: string;
    language: string;
    gallery: boolean;
    page: number;
    pageSize: number;
    selectedId: string | null;
    previewLang: Lang;
};
function readRegisterContext(key: string, primary: Lang): RegisterContext {
    const defaults: RegisterContext = {
        query: '',
        kind: 'all',
        visibility: 'all',
        language: 'all',
        gallery: false,
        page: 1,
        pageSize: 12,
        selectedId: null,
        previewLang: primary,
    };
    try {
        const value = JSON.parse(sessionStorage.getItem(key) || 'null');
        if (!value || typeof value !== 'object') return defaults;
        return {
            query:
                typeof value.query === 'string'
                    ? value.query.slice(0, 500)
                    : '',
            kind: ['all', ...typeChoices].includes(value.kind)
                ? value.kind
                : 'all',
            visibility: ['all', 'live', 'draft'].includes(value.visibility)
                ? value.visibility
                : 'all',
            language: ['all', ...CMS_LANGUAGES].includes(value.language)
                ? value.language
                : 'all',
            gallery: value.gallery === true,
            page:
                Number.isInteger(value.page) && value.page > 0 ? value.page : 1,
            pageSize: [12, 24, 48].includes(value.pageSize)
                ? value.pageSize
                : 12,
            selectedId:
                typeof value.selectedId === 'string' ? value.selectedId : null,
            previewLang: CMS_LANGUAGES.includes(value.previewLang)
                ? value.previewLang
                : primary,
        };
    } catch {
        return defaults;
    }
}

export function CmsRegister({
    entries,
    member,
    scope,
    go,
    liveUrl,
    homeUrl,
    canManage,
}: Pick<CmsProps, 'entries' | 'member' | 'go' | 'liveUrl' | 'homeUrl'> & {
    canManage: boolean;
    scope: string;
}) {
    const { t, locale } = useT();
    const format = useFormat();
    const primary: Lang = locale === 'fr' ? 'fr' : 'en';
    const contextKey = 'cms-register-v1-' + scope + '-' + member;
    const [initial] = useState(() => readRegisterContext(contextKey, primary));
    const [query, setQuery] = useState(initial.query);
    const [kind, setKind] = useState(initial.kind);
    const [visibility, setVisibility] = useState(initial.visibility);
    const [language, setLanguage] = useState(initial.language);
    const [gallery, setGallery] = useState(initial.gallery);
    const [page, setPage] = useState(initial.page);
    const [pageSize, setPageSize] = useState(initial.pageSize);
    const [selectedId, setSelectedId] = useState<string | null>(
        initial.selectedId,
    );
    const [previewLang, setPreviewLang] = useState<Lang>(initial.previewLang);
    const saveContext = (selection = selectedId) => {
        try {
            sessionStorage.setItem(
                contextKey,
                JSON.stringify({
                    query,
                    kind,
                    visibility,
                    language,
                    gallery,
                    page,
                    pageSize,
                    selectedId: selection,
                    previewLang,
                }),
            );
        } catch {
            // Browsing still works with storage unavailable.
        }
    };
    useEffect(() => {
        saveContext();
    });
    const openRecord = (id: string) => {
        saveContext(id);
        go('cms', id);
    };
    const inspector = useRef<HTMLElement>(null);
    const all = entries.filter((entry) => entry.kind !== 'offer');
    // Publication revisions and public availability are not the same: a
    // disabled locale or an ambiguous public route has no live destination.
    const isPublic = (entry: Entry) =>
        CMS_LANGUAGES.some((lang) => {
            const href = liveUrl(entry, lang);
            return Boolean(href && href !== '#');
        });
    const filtered = all.filter((entry) => {
        const text = [
            t(names[entry.kind]),
            entry.id,
            ...CMS_LANGUAGES.flatMap((lang) => [
                entry.draft[lang].title,
                entry.draft[lang].summary,
            ]),
        ]
            .join(' ')
            .toLowerCase();
        return (
            matchesType(entry.kind, kind) &&
            (visibility === 'all' ||
                (visibility === 'live'
                    ? isPublic(entry)
                    : status(entry) !== 'Published')) &&
            (language === 'all' ||
                CMS_LANGUAGES.some(
                    (lang) =>
                        lang === language && cmsCopyPresent(entry.draft[lang]),
                )) &&
            text.includes(query.trim().toLowerCase())
        );
    });
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const currentPage = Math.min(page, pages);
    const visible = filtered.slice(
        (currentPage - 1) * pageSize,
        currentPage * pageSize,
    );
    const first = visible.length ? (currentPage - 1) * pageSize + 1 : 0;
    const last = visible.length ? first + visible.length - 1 : 0;
    const selected =
        visible.find((entry) => entry.id === selectedId) ?? visible[0];
    const displayedLanguage =
        CMS_LANGUAGES.find((lang) => lang === language) ?? primary;
    const previewUrl = selected ? liveUrl(selected, previewLang) : '';
    const isLive = Boolean(
        selected?.published && previewUrl && previewUrl !== '#',
    );
    const preview = isLive ? selected?.published : selected?.draft;
    function select(entry: Entry) {
        setSelectedId(entry.id);
        if (window.matchMedia('(max-width: 760px)').matches) {
            requestAnimationFrame(() =>
                inspector.current?.scrollIntoView({
                    behavior: window.matchMedia(
                        '(prefers-reduced-motion: reduce)',
                    ).matches
                        ? 'instant'
                        : 'smooth',
                    block: 'start',
                }),
            );
        }
    }
    function clear() {
        setQuery('');
        setKind('all');
        setVisibility('all');
        setLanguage('all');
        setPage(1);
    }
    const statusBadge = (entry: Entry) => (
        <span
            className="cms-wb-status"
            data-status={status(entry) === 'Published' ? 'published' : 'draft'}
        >
            <i aria-hidden="true" />
            {t(status(entry))}
        </span>
    );
    return (
        <section className="cms-wb-register" aria-label={t('Content manager')}>
            <h1 className="sr-only">{t('Manage website content')}</h1>
            <header className="cms-wb-register-head">
                <div className="cms-wb-register-tools">
                    <CmsLocalePicker
                        value={language}
                        locales={[
                            { code: 'all', label: t('All languages') },
                            ...CMS_LANGUAGES.map((lang) => ({
                                code: lang,
                                label:
                                    t(CMS_LANGUAGE_NAMES[lang]) +
                                    ' (' +
                                    lang.toUpperCase() +
                                    ')',
                            })),
                        ]}
                        onChange={(value) => {
                            setLanguage(value);
                            setPage(1);
                        }}
                        label={t('Content language')}
                    />
                    <span className="cms-wb-status" data-status="published">
                        <b>{format.number(all.filter(isPublic).length)}</b>{' '}
                        {t('Live on site')}
                    </span>
                    <span className="cms-wb-status" data-status="draft">
                        <b>
                            {format.number(
                                all.filter(
                                    (entry) => status(entry) !== 'Published',
                                ).length,
                            )}
                        </b>{' '}
                        {t('With drafts')}
                    </span>
                    <HelpTip label={t('Publishing help')}>
                        {t(
                            'Save a draft to keep changes private. Publish to replace the version visitors see in both languages.',
                        )}
                    </HelpTip>
                </div>
                <div className="cms-wb-register-tools">
                    {Boolean(homeUrl(primary)) && (
                        <a
                            className="v-button v-secondary v-size-sm"
                            href={homeUrl(primary)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink size={15} />
                            {t('View website')}
                        </a>
                    )}
                    {canManage && (
                        <>
                            <Button
                                size="sm"
                                onClick={() => go('cms', 'new-work')}
                            >
                                <FolderPlus size={15} />
                                {readCopy(keyFor(member, 'new-work'))
                                    ? t('Resume showcase')
                                    : t('New showcase')}
                            </Button>
                            <Button
                                size="sm"
                                variant="primary"
                                onClick={() => go('cms', 'new-article')}
                            >
                                <Plus size={16} />
                                {readCopy(keyFor(member, 'new-article'))
                                    ? t('Resume article')
                                    : t('New article')}
                            </Button>
                        </>
                    )}
                </div>
            </header>
            <Panel className="cms-wb-register-frame">
                <div className="cms-wb-register-main">
                    <div className="cms-wb-filterbar">
                        <label className="cms-wb-search">
                            <Search size={16} />
                            <input
                                type="search"
                                aria-label={t('Search both languages')}
                                placeholder={t('Search both languages')}
                                value={query}
                                onChange={(event) => {
                                    setQuery(event.target.value);
                                    setPage(1);
                                }}
                            />
                        </label>
                        <Combobox
                            value={kind}
                            label={t('Content type')}
                            options={[
                                {
                                    value: 'all',
                                    label:
                                        t('All content') +
                                        ' · ' +
                                        format.number(all.length),
                                },
                                ...typeChoices.map((type) => ({
                                    value: type,
                                    label:
                                        t(typeLabels[type]) +
                                        ' · ' +
                                        format.number(
                                            all.filter((entry) =>
                                                matchesType(entry.kind, type),
                                            ).length,
                                        ),
                                })),
                            ]}
                            onChange={(value) => {
                                setKind(value);
                                setPage(1);
                            }}
                        />
                        <Combobox
                            value={visibility}
                            label={t('Publication status')}
                            options={[
                                { value: 'all', label: t('All statuses') },
                                { value: 'live', label: t('Live on site') },
                                { value: 'draft', label: t('With drafts') },
                            ]}
                            onChange={(value) => {
                                setVisibility(value);
                                setPage(1);
                            }}
                        />
                        <div
                            className="cms-wb-display-toggle"
                            role="group"
                            aria-label={t('Layout')}
                        >
                            <Button
                                size="sm"
                                variant="ghost"
                                aria-label={t('List view')}
                                title={t('List view')}
                                aria-pressed={!gallery}
                                onClick={() => setGallery(false)}
                            >
                                <Rows3 size={17} />
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                aria-label={t('Gallery view')}
                                title={t('Gallery view')}
                                aria-pressed={gallery}
                                onClick={() => setGallery(true)}
                            >
                                <LayoutGrid size={17} />
                            </Button>
                        </div>
                    </div>
                    {!gallery && (
                        <div
                            className="cms-wb-register-row cms-wb-column-head"
                            aria-hidden="true"
                        >
                            <span>{t('Title')}</span>
                            <span>{t('Type')}</span>
                            <span>{t('Status')}</span>
                            <span>{t('Last edited')}</span>
                            <span />
                        </div>
                    )}
                    <div
                        className={
                            gallery ? 'cms-wb-gallery' : 'cms-wb-record-list'
                        }
                    >
                        {visible.map((entry) => {
                            const shown = entry.draft[
                                displayedLanguage
                            ].title.trim()
                                ? displayedLanguage
                                : displayedLanguage === 'en'
                                  ? 'fr'
                                  : 'en';
                            const alternate = shown === 'en' ? 'fr' : 'en';
                            const working = readCopy(keyFor(member, entry.id));
                            const title =
                                entry.draft[shown].title.trim() ||
                                t('Untitled');
                            const Icon = kindIcons[entry.kind];
                            return (
                                <div
                                    className="cms-wb-record-wrap"
                                    key={entry.id}
                                    data-selected={selected?.id === entry.id}
                                    data-kind={entry.kind}
                                >
                                    <button
                                        className="cms-wb-register-row cms-wb-record"
                                        type="button"
                                        aria-pressed={selected?.id === entry.id}
                                        onClick={() => select(entry)}
                                    >
                                        <span className="cms-wb-record-name">
                                            <img
                                                src={
                                                    entry.draft.cover?.url ||
                                                    photo(entry.draft.image)
                                                }
                                                alt=""
                                                loading="lazy"
                                            />
                                            <span>
                                                <strong lang={shown}>
                                                    {title}
                                                </strong>
                                                <small
                                                    lang={
                                                        entry.draft[
                                                            alternate
                                                        ].title.trim()
                                                            ? alternate
                                                            : primary
                                                    }
                                                >
                                                    {entry.draft[
                                                        alternate
                                                    ].title.trim() ||
                                                        t(
                                                            alternate === 'fr'
                                                                ? 'French title pending'
                                                                : 'English title pending',
                                                        )}
                                                </small>
                                                {gallery && (
                                                    <small>
                                                        {
                                                            entry.draft[shown]
                                                                .summary
                                                        }
                                                    </small>
                                                )}
                                            </span>
                                        </span>
                                        <span className="cms-wb-record-type">
                                            <span className="cms-wb-type-icon">
                                                <Icon size={15} />
                                            </span>
                                            {t(names[entry.kind])}
                                        </span>
                                        <span>
                                            {statusBadge(entry)}
                                            {working &&
                                                !same(
                                                    working.content,
                                                    entry.draft,
                                                ) && (
                                                    <small>
                                                        {t('Unsaved edits')}
                                                    </small>
                                                )}
                                        </span>
                                        <time dateTime={entry.updated}>
                                            {format.dateTime(entry.updated)}
                                        </time>
                                    </button>
                                    {canManage && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="cms-wb-edit-row"
                                            aria-label={
                                                t('Open editor') + ' · ' + title
                                            }
                                            title={t('Open editor')}
                                            onClick={() => openRecord(entry.id)}
                                        >
                                            <PencilLine size={16} />
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                    {filtered.length === 0 && (
                        <div className="cms-wb-empty">
                            <Search size={20} />
                            <strong>{t('No matching content')}</strong>
                            <Button size="sm" onClick={clear}>
                                {t('Clear filters')}
                            </Button>
                        </div>
                    )}
                    <footer className="cms-wb-count cms-wb-pagination">
                        <span aria-live="polite">
                            {t(':first–:last of :total', {
                                first: format.number(first),
                                last: format.number(last),
                                total: format.number(filtered.length),
                            })}
                        </span>
                        <div className="cms-wb-register-tools">
                            <Combobox
                                label={t('Rows per page')}
                                value={String(pageSize)}
                                options={[12, 24, 48].map((size) => ({
                                    value: String(size),
                                    label: format.number(size),
                                }))}
                                onChange={(value) => {
                                    setPageSize(Number(value));
                                    setPage(1);
                                }}
                            />
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={currentPage <= 1}
                                aria-label={t('Previous page')}
                                onClick={() => setPage(currentPage - 1)}
                            >
                                <ChevronLeft size={16} />
                            </Button>
                            <span aria-live="polite">
                                {format.number(currentPage)} /{' '}
                                {format.number(pages)}
                            </span>
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={currentPage >= pages}
                                aria-label={t('Next page')}
                                onClick={() => setPage(currentPage + 1)}
                            >
                                <ChevronRight size={16} />
                            </Button>
                        </div>
                    </footer>
                </div>
                {selected && preview && (
                    <aside
                        className="cms-wb-register-inspector"
                        ref={inspector}
                        aria-label={t('Content preview')}
                    >
                        <Panel
                            className="cms-wb-selected"
                            title={
                                <span className="cms-wb-panel-title">
                                    <Globe2 size={18} />
                                    {t(names[selected.kind])}
                                </span>
                            }
                            actions={statusBadge(selected)}
                        >
                            <div className="cms-wb-cover">
                                <img
                                    src={
                                        preview.cover?.url ||
                                        photo(preview.image)
                                    }
                                    alt=""
                                />
                            </div>
                            <div className="cms-wb-preview-body">
                                <CmsLocalePicker
                                    value={previewLang}
                                    locales={CMS_LANGUAGES.map((lang) => ({
                                        code: lang,
                                        label:
                                            t(CMS_LANGUAGE_NAMES[lang]) +
                                            ' (' +
                                            lang.toUpperCase() +
                                            ')',
                                    }))}
                                    onChange={setPreviewLang}
                                    label={t('Preview language')}
                                />
                                <div className="cms-wb-preview-label">
                                    {t(isLive ? 'Live on site' : 'Draft')}
                                </div>
                                <h2 lang={previewLang}>
                                    {preview[previewLang].title ||
                                        t('Untitled')}
                                </h2>
                                {preview[previewLang].summary && (
                                    <p lang={previewLang}>
                                        {preview[previewLang].summary}
                                    </p>
                                )}
                                <small>
                                    {t('Last edited')} ·{' '}
                                    {format.dateTime(selected.updated)}
                                </small>
                                <div className="cms-wb-preview-actions">
                                    {previewUrl && previewUrl !== '#' && (
                                        <a
                                            className="v-button v-secondary v-size-sm"
                                            href={previewUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ExternalLink size={14} />
                                            {t('View live')}
                                        </a>
                                    )}
                                    {canManage && (
                                        <Button
                                            size="sm"
                                            variant="primary"
                                            onClick={() =>
                                                openRecord(selected.id)
                                            }
                                        >
                                            <PencilLine size={15} />
                                            {t('Open editor')}
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </Panel>
                        <Panel
                            className="cms-wb-publication"
                            title={
                                <span className="cms-wb-panel-title">
                                    <Layers size={18} />
                                    {t('Publishing')}
                                </span>
                            }
                        >
                            {CMS_LANGUAGES.map((lang) => {
                                const localeStatus =
                                    cmsEntryLocaleStatus(selected, lang) ??
                                    'missing';
                                return (
                                    <div className="cms-wb-meta-row" key={lang}>
                                        <Globe2 size={15} />
                                        <span>
                                            {t(CMS_LANGUAGE_NAMES[lang])}
                                        </span>
                                        <span
                                            className="cms-wb-status"
                                            data-status={localeStatus}
                                        >
                                            {t(localeLabels[localeStatus])}
                                        </span>
                                        {!cmsCopyComplete(
                                            selected.draft[lang],
                                            selected.kind,
                                        ) &&
                                            localeStatus !== 'missing' && (
                                                <small>
                                                    {t('Translation pending')}
                                                </small>
                                            )}
                                    </div>
                                );
                            })}
                            <p className="cms-wb-publication-note">
                                {t('Drafts stay private until published.')}
                            </p>
                        </Panel>
                    </aside>
                )}
            </Panel>
        </section>
    );
}
