import { CmsLocalePicker } from '@/components/design-system/CmsLocalePicker';
import { SplitPane } from '@/components/design-system/SplitPane';
import { TabList } from '@/components/design-system/TabList';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { MediaField } from '@/components/design-system/MediaPicker';
import { useT } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpRight,
    Check,
    Copy,
    ExternalLink,
    Eye,
    EyeOff,
    FileDown,
    FilePenLine,
    FilePlus2,
    Globe2,
    GripVertical,
    Image,
    Layers3,
    LayoutPanelTop,
    Link2,
    Monitor,
    PanelBottom,
    PanelLeftClose,
    Settings,
    PanelRightClose,
    PanelRightOpen,
    PanelTop,
    Plus,
    RotateCcw,
    Save,
    Smartphone,
    Tablet,
    Trash2,
    Type,
    Undo2,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    isAllowedEditorVisit,
    matchesScope,
    reconcileSavedPage,
    type ConfirmedDeparture,
    type ParkedPageDraft,
} from './page-draft-guard';
import { Slider } from '@/components/design-system/Slider';
import type { Entry } from '@/components/design-system/cmsModel';
import type { Props } from '../../types';
import { PageCanvas, type Device, type CanvasZoom } from './page-canvas';
import {
    downloadPath,
    downloads,
    isPageDownloadAddress,
} from './site-downloads';
import { SectionIconPicker } from './SectionIconPicker';
import {
    block,
    imageURL,
    pageHref,
    templates,
    uid,
    type Layout,
    type PageBlock,
    type PageCopy,
    type SectionSettings,
} from './site-pages';

type Lang = 'en' | 'fr';

type BuilderBlock = PageBlock &
    SectionSettings & {
        section?: string | null;
    };

type BuilderLayout = Omit<Layout, 'blocks'> & {
    blocks: BuilderBlock[];
    description?: Record<Lang, string>;
};

// One fallback slot for a live tab when sessionStorage cannot retain edits.
// Never restore it to a different actor, organisation or page.
let parkedHistoryDraft: ParkedPageDraft<BuilderLayout> | null = null;

if (typeof window !== 'undefined') {
    router.on('navigate', ({ detail: { page } }) => {
        if (!parkedHistoryDraft) return;
        const { auth, workspace } = page.props;
        if (
            String(auth?.user?.id ?? '') !== parkedHistoryDraft.scope.user ||
            (workspace?.currentOrganization &&
                (workspace.currentOrganization.id !==
                    parkedHistoryDraft.scope.organization ||
                    !workspace.permissions.some((code) =>
                        ['publishing.manage', 'access.manage'].includes(code),
                    )))
        ) {
            parkedHistoryDraft = null;
        }
    });
}

type BuilderPage = {
    id: string;
    template: string;
    path: string;
    publicSlug?: string;
    publicHome?: true;
    locales: { en: string; fr: string | null };
    updated: string | null;
    summary: {
        en: { title: string; summary: string };
        fr: { title: string; summary: string };
    };
    draft: BuilderLayout | null;
    live: BuilderLayout | null;
};

type PublishedOfferOption = { code: string; en: string; fr: string };

type PageBuilderProp = {
    pages: BuilderPage[];
    creationState: 'ready' | 'no_site' | 'needs_english';
    publicBase: string;
    publishedOffers?: PublishedOfferOption[];
};

type CmsProp = {
    entries: Entry[];
};

const tools = {
    text: { name: 'Text', icon: Type },
    feature: { name: 'Image and text', icon: Image },
    callout: { name: 'Call to action', icon: PanelBottom },
    download: { name: 'Publication or template', icon: FileDown },
};
const actionTypes = ['text', 'feature', 'callout', 'download'] as const;
const nativeIcons: Record<string, typeof PanelTop> = {
    hero: LayoutPanelTop,
    intro: LayoutPanelTop,
    band: Link2,
    story: Type,
    services: Layers3,
    tools: Settings,
    journal: FilePenLine,
    gallery: Image,
    offers: PanelBottom,
    publication: FileDown,
};

const downloadFields = (
    item?: (typeof downloads)[number],
): Partial<BuilderBlock> => ({
    icon: item?.icon ?? 'booklet',
    href: item ? downloadPath(item, 'en') : '',
    en: {
        marker: 'Publication',
        title: '',
        text: '',
        action: 'Download',
        alt: '',
        ...item?.en,
    },
    fr: {
        marker: 'Publication',
        title: '',
        text: '',
        action: 'Télécharger',
        alt: '',
        ...item?.fr,
    },
});

const descriptionOf = (page: BuilderLayout, lang: Lang) =>
    page.description?.[lang]?.trim() ?? '';

const serial = ({ description: _description, ...layout }: BuilderLayout) => {
    const description = {
        en: descriptionOf({ ...layout, description: _description }, 'en'),
        fr: descriptionOf({ ...layout, description: _description }, 'fr'),
    };
    return JSON.stringify(
        description.en || description.fr ? { ...layout, description } : layout,
    );
};

const fieldNames: Record<keyof PageCopy, string> = {
    title: 'Heading',
    marker: 'Section label',
    text: 'Body text',
    action: 'Button label',
    alt: 'Image description',
};

const cleanSlug = (title: string) =>
    title
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .slice(0, 70)
        .replace(/^-|-$/g, '');

function readLocal(key: string): { base: string; page: BuilderLayout } | null {
    try {
        return JSON.parse(sessionStorage.getItem(key) || 'null');
    } catch {
        return null;
    }
}

function remember(
    key: string,
    item: { base: string; page: BuilderLayout } | null,
) {
    try {
        if (item) sessionStorage.setItem(key, JSON.stringify(item));
        else sessionStorage.removeItem(key);
        return true;
    } catch {
        return false;
    }
}

function Modal({
    name,
    close,
    children,
    toolbar,
}: {
    name: string;
    close: () => void;
    children: ReactNode;
    toolbar?: ReactNode;
}) {
    const { t } = useT();
    const dialog = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const el = dialog.current;
        if (!el) return;
        el.showModal();
        el.querySelector<HTMLButtonElement>('[data-initial-focus]')?.focus();
        return () => {
            if (el.open) el.close();
        };
    }, []);
    return (
        <dialog
            ref={dialog}
            className={'pg-modal' + (toolbar ? ' pg-full' : '')}
            aria-label={name}
            onCancel={close}
        >
            <div className="pg-modal-title">
                <h2>{name}</h2>
                {toolbar}
                <button
                    aria-label={t('Close dialog')}
                    type="button"
                    className="pg-tool"
                    onClick={close}
                >
                    <X size={19} />
                </button>
            </div>
            {children}
        </dialog>
    );
}

function Preview({
    pageId,
    title,
    lang,
    previewUrl,
    locales,
    draft,
    close,
}: {
    pageId: string;
    title: string;
    lang: Lang;
    previewUrl: string;
    locales: readonly { code: Lang; label: string }[];
    draft?: BuilderLayout;
    close: () => void;
}) {
    const { t } = useT();
    const [device, setDevice] = useState<Device>('desktop');
    const [token] = useState(() => uid());
    const frame = useRef<HTMLIFrameElement>(null);
    const [previewLang, setPreviewLang] = useState<Lang>(lang);
    const actualUrl = previewUrl.startsWith('/' + lang + '/')
        ? previewUrl.replace('/' + lang + '/', '/' + previewLang + '/')
        : previewUrl.replace(/([?&]lang=)(en|fr)\b/, '$1' + previewLang);
    const source = draft
        ? actualUrl +
          (actualUrl.includes('?') ? '&' : '?') +
          new URLSearchParams({ 'layout-preview': token }).toString()
        : actualUrl;
    useEffect(() => {
        if (!draft) return;
        function send(event: MessageEvent) {
            const child = frame.current?.contentWindow;
            if (
                !child ||
                event.source !== child ||
                event.origin !== location.origin ||
                event.data?.layoutReady !== token
            )
                return;
            child.postMessage(
                { layoutToken: token, layout: draft },
                location.origin,
            );
        }
        window.addEventListener('message', send);
        return () => window.removeEventListener('message', send);
    }, [draft, token]);
    return (
        <Modal
            close={close}
            name={t('Draft preview')}
            toolbar={
                <div className="pg-framebar">
                    <span>{title}</span>
                    <CmsLocalePicker
                        value={previewLang}
                        locales={locales}
                        label={t('Preview language')}
                        onChange={setPreviewLang}
                    />
                    <div
                        className="pg-tabs"
                        role="group"
                        aria-label={t('Preview device')}
                    >
                        {(
                            [
                                ['desktop', 'Desktop', Monitor],
                                ['tablet', 'Tablet', Tablet],
                                ['mobile', 'Mobile', Smartphone],
                            ] as const
                        ).map(([id, name, Icon]) => (
                            <button
                                type="button"
                                key={id}
                                aria-pressed={device === id}
                                onClick={() => setDevice(id)}
                            >
                                <Icon size={15} />
                                {t(name)}
                            </button>
                        ))}
                    </div>
                </div>
            }
        >
            <iframe
                key={pageId + '-' + previewLang}
                className={device === 'desktop' ? '' : 'pg-' + device}
                title={t('Website draft')}
                ref={frame}
                src={source}
            />
        </Modal>
    );
}

function NewPage({
    all,
    createUrl,
    close,
}: {
    all: BuilderPage[];
    createUrl: string;
    close: () => void;
}) {
    const { t } = useT();
    const [title, setTitle] = useState('');
    const [french, setFrench] = useState('');
    const [slug, setSlug] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [start, setStart] = useState<'text' | 'feature' | 'landing'>('text');
    const path = cleanSlug(slug || title);
    return (
        <Modal name={t('New page')} close={close}>
            <form
                className="pg-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!title.trim() || !path) {
                        setError(
                            t(
                                'Enter a title and a web address with at least one letter or number.',
                            ),
                        );
                        return;
                    }
                    if (all.some((item) => item.path === '/' + path)) {
                        setError(
                            t(
                                'Another page already uses that address. Choose a different one.',
                            ),
                        );
                        return;
                    }
                    setBusy(true);
                    setError('');
                    const first = block(start === 'landing' ? 'text' : start);
                    const contact = block('callout');
                    const sections =
                        start === 'landing'
                            ? [
                                  first,
                                  {
                                      ...contact,
                                      href: '/en/contact/',
                                      en: {
                                          ...contact.en,
                                          action: 'Contact us',
                                      },
                                      fr: {
                                          ...contact.fr,
                                          action: 'Contactez-nous',
                                      },
                                  },
                              ]
                            : [first];
                    router.post(
                        createUrl,
                        {
                            title: title.trim(),
                            french: french.trim() || null,
                            slug: path,
                            blocks: sections.map((section) => ({
                                ...section,
                                section: null,
                            })),
                        },
                        {
                            onSuccess: () => {
                                setBusy(false);
                                close();
                            },
                            onError: (errors) => {
                                setBusy(false);
                                setError(
                                    Object.values(errors)[0] ??
                                        t(
                                            'Could not create the draft. Try again.',
                                        ),
                                );
                            },
                        },
                    );
                }}
            >
                {!all.some((item) => item.path === '/privacy') && (
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => {
                            setTitle('Privacy policy');
                            setFrench('Politique de confidentialité');
                            setSlug('privacy');
                            setStart('text');
                            setError('');
                        }}
                    >
                        {t('Privacy policy starter')}
                    </Button>
                )}
                {path === 'privacy' && (
                    <p>
                        {t(
                            'Publish this page to update the public privacy policy. Its search description is also shown in the privacy dialog.',
                        )}
                    </p>
                )}
                <label>
                    {t('Page title')}
                    <input
                        autoFocus
                        required
                        value={title}
                        maxLength={125}
                        placeholder={t('For example, Training workshops')}
                        onChange={(e) => setTitle(e.target.value)}
                    />
                </label>
                <label>
                    {t('French title (optional)')}
                    <input
                        value={french}
                        maxLength={125}
                        lang="fr"
                        onChange={(e) => setFrench(e.target.value)}
                    />
                </label>
                <label>
                    {t('Web address')}
                    <input
                        aria-label={t('Web address')}
                        value={slug}
                        maxLength={70}
                        placeholder={path || 'training-workshops'}
                        onChange={(e) => setSlug(e.target.value)}
                    />
                    <small>/{path || '…'}</small>
                </label>
                <div className="pg-choice-field">
                    <span>{t('First section')}</span>
                    <Combobox
                        label={t('First section')}
                        value={start}
                        options={[
                            { value: 'text', label: t('Text') },
                            { value: 'feature', label: t('Image and text') },
                            {
                                value: 'landing',
                                label: t('Landing page starter'),
                            },
                        ]}
                        onChange={(choice) => {
                            if (
                                choice === 'text' ||
                                choice === 'feature' ||
                                choice === 'landing'
                            )
                                setStart(choice);
                        }}
                    />
                </div>
                <p>
                    {t(
                        'Add this page to a menu after publishing. Its address stays the same when you rename it.',
                    )}
                </p>
                {error && (
                    <p className="pg-warning" role="alert">
                        {error}
                    </p>
                )}
                <div className="pg-end">
                    <button type="button" className="pg-button" onClick={close}>
                        {t('Cancel')}
                    </button>
                    <button disabled={busy} className="ws-action" type="submit">
                        <FilePlus2 size={17} />
                        {t('Create draft')}
                    </button>
                </div>
            </form>
        </Modal>
    );
}

/** Port of prototype office/Pages.tsx wired to PageBuilderController. */
export function PagesScreen({ organization, capabilities }: Props) {
    const { t } = useT();
    const [newPage, setNewPage] = useState(false);
    const page = usePage<{
        pageBuilder: PageBuilderProp;
        cms: CmsProp;
        auth: { user: { id: number } };
    }>();
    const { pageBuilder, cms } = page.props;
    const base = `/work/${organization.slug}/publishing`;
    const query = page.url.includes('?')
        ? page.url.slice(page.url.indexOf('?') + 1)
        : '';
    const requestedId = new URLSearchParams(query).get('page');

    const all = pageBuilder.pages.filter((p) => p.draft !== null);
    const active =
        all.find((p) => p.id === requestedId) ??
        all.find((p) => p.template === 'home') ??
        all[0];

    if (!active || !active.draft) {
        const create =
            capabilities.manage && pageBuilder.creationState === 'ready';
        return (
            <section
                className="pg pg-studio"
                aria-label={t('Page builder')}
                data-workspace="publishing"
            >
                <div className="pg-entry pg-entry-empty">
                    <span className="v-icon-tile" aria-hidden="true">
                        <LayoutPanelTop size={22} />
                    </span>
                    <div className="pg-entry-context">
                        <h2>{t('Website pages')}</h2>
                        <p>
                            {!capabilities.manage
                                ? t('No pages are available to view.')
                                : pageBuilder.creationState === 'no_site'
                                  ? t('Set up a website before creating pages.')
                                  : pageBuilder.creationState ===
                                      'needs_english'
                                    ? t(
                                          'Enable English for this website before creating pages.',
                                      )
                                    : t(
                                          'No pages yet. Create a draft to get started.',
                                      )}
                        </p>
                    </div>
                    {create && (
                        <Button
                            type="button"
                            variant="primary"
                            onClick={() => setNewPage(true)}
                        >
                            <Plus size={17} aria-hidden="true" />{' '}
                            {t('New page')}
                        </Button>
                    )}
                </div>
                {create && newPage && (
                    <NewPage
                        all={all}
                        createUrl={`${base}/page-builder/pages`}
                        close={() => setNewPage(false)}
                    />
                )}
            </section>
        );
    }

    return (
        <Editor
            key={page.props.auth.user.id + '-' + active.id}
            organization={organization}
            capabilities={capabilities}
            creationState={pageBuilder.creationState}
            all={all}
            active={active}
            saved={active.draft}
            live={active.live ?? undefined}
            entries={cms.entries}
            publishedOffers={pageBuilder.publishedOffers ?? []}
            publicBase={pageBuilder.publicBase}
            base={base}
            member={String(page.props.auth.user.id)}
        />
    );
}

function Editor({
    organization,
    capabilities,
    creationState,
    all,
    active,
    saved,
    live,
    entries,
    publishedOffers,
    base,
    member,
}: {
    organization: Props['organization'];
    capabilities: Props['capabilities'];
    creationState: PageBuilderProp['creationState'];
    all: BuilderPage[];
    active: BuilderPage;
    saved: BuilderLayout;
    live?: BuilderLayout;
    entries: Entry[];
    publishedOffers: PublishedOfferOption[];
    publicBase: string;
    base: string;
    member: string;
}) {
    const { t, tc, locale } = useT();
    const canLinkOffer = Boolean(active.publicSlug);
    const isPublishedOffer = (code: string) =>
        publishedOffers.some((offer) => offer.code === code);
    const key = 'ew-editor:layout:' + member + ':' + saved.id;
    const [draft, setDraft] = useState<BuilderLayout>(saved);
    const latestDraft = useRef(draft);
    latestDraft.current = draft;
    const [baseSerial, setBaseSerial] = useState(serial(saved));
    const [selected, setSelected] = useState(draft.blocks[0]?.id ?? '');
    const [lang, setLang] = useState<Lang>('en');
    const locales: { code: Lang; label: string }[] = [
        { code: 'en', label: t('English') },
        ...(active.locales.fr
            ? [{ code: 'fr' as const, label: t('French') }]
            : []),
    ];
    const [dialog, setDialog] = useState<
        | ''
        | 'preview'
        | 'create'
        | 'discard'
        | 'unpublish'
        | 'reset'
        | 'remove'
        | 'page-settings'
    >('');
    const pagePicker = useRef<HTMLDivElement>(null);
    const [switchTarget, setSwitchTarget] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [stored, setStored] = useState(true);
    const confirmation = useRef<ConfirmedDeparture | null>(null);
    const translateRef = useRef(t);
    const [restoring, setRestoring] = useState(false);
    const [tab, setTab] = useState<'copy' | 'style' | 'settings'>('copy');
    const [focusCanvas, setFocusCanvas] = useState(false);
    const [zoom, setZoom] = useState<CanvasZoom>('fit');
    const [savedPreviewRevision, setSavedPreviewRevision] = useState(0);
    const addSection = useRef<HTMLDetailsElement>(null);
    const uiKey = 'ew-pg-ui-v1:' + member;
    const [ui, setUi] = useState<{
        device: Device;
        inspector: boolean;
        outline: boolean;
    }>(() => {
        try {
            const v = JSON.parse(localStorage.getItem(uiKey) || '{}');
            return {
                device: ['desktop', 'tablet', 'mobile'].includes(v.device)
                    ? v.device
                    : 'desktop',
                inspector: v.inspector !== false,
                outline: v.outline !== false,
            };
        } catch {
            return { device: 'desktop', inspector: true, outline: true };
        }
    });
    const { device, inspector: inspectorOpen, outline: outlineOpen } = ui;
    function setPrefs(next: Partial<typeof ui>) {
        const merged = { ...ui, ...next };
        setUi(merged);
        try {
            localStorage.setItem(uiKey, JSON.stringify(merged));
        } catch {
            /* storage may be unavailable */
        }
    }
    const [drag, setDrag] = useState('');
    const [indicator, setIndicator] = useState('');
    const inspector = useRef<HTMLDivElement>(null);

    const template = templates.find((t) => t.id === active.template);
    const dirty = serial(draft) !== serial(saved);
    const published = live !== undefined && serial(live) === serial(draft);
    const stale = baseSerial !== serial(saved) && !busy;

    useEffect(() => {
        translateRef.current = t;
    }, [t]);

    // Both existing sessionStorage recovery and the volatile history fallback
    // wait for a fresh authorised response before exposing unsaved edits.
    useEffect(() => {
        const scope = {
            user: member,
            organization: organization.id,
            page: active.id,
        };
        if (!capabilities.manage) {
            if (
                parkedHistoryDraft &&
                matchesScope(parkedHistoryDraft.scope, scope)
            ) {
                parkedHistoryDraft = null;
            }
            setRestoring(false);
            return;
        }
        const local = readLocal(key);
        const candidate =
            parkedHistoryDraft && matchesScope(parkedHistoryDraft.scope, scope)
                ? parkedHistoryDraft
                : local &&
                    typeof local.base === 'string' &&
                    local.page?.id === active.id &&
                    Array.isArray(local.page.blocks)
                  ? { scope, page: local.page, base: local.base }
                  : null;
        if (!candidate) return;
        let currentRequest = true;
        let cancel: (() => void) | undefined;
        setRestoring(true);
        router.reload({
            onCancelToken: (token) => {
                cancel = token.cancel;
            },
            onSuccess: (page) => {
                if (!currentRequest) return;
                const fresh = page.props as typeof page.props & {
                    organization?: { id: number };
                    capabilities?: { manage: boolean };
                    view?: string;
                    pageBuilder?: PageBuilderProp;
                };
                const current = Array.isArray(fresh.pageBuilder?.pages)
                    ? fresh.pageBuilder.pages.find(
                          (entry) => entry.id === candidate.scope.page,
                      )
                    : undefined;
                if (
                    page.component !== 'publishing/index' ||
                    fresh.view !== 'pages' ||
                    String(fresh.auth?.user?.id ?? '') !==
                        candidate.scope.user ||
                    fresh.organization?.id !== candidate.scope.organization ||
                    fresh.capabilities?.manage !== true ||
                    !current?.draft ||
                    current.draft.id !== candidate.scope.page
                ) {
                    if (parkedHistoryDraft === candidate)
                        parkedHistoryDraft = null;
                    setError(
                        translateRef.current(
                            'The unsaved page could not be restored. Review the saved draft.',
                        ),
                    );
                    return;
                }
                if (parkedHistoryDraft === candidate) parkedHistoryDraft = null;
                // A changed saved version must retain the existing stale
                // conflict guard; never relabel this as a current saved base.
                setDraft(candidate.page);
                setBaseSerial(candidate.base);
                setSelected(candidate.page.blocks[0]?.id ?? '');
                setStored(
                    remember(key, {
                        page: candidate.page,
                        base: candidate.base,
                    }),
                );
            },
            onError: () => {
                if (currentRequest)
                    setError(
                        translateRef.current(
                            'The unsaved page could not be restored. Review the saved draft.',
                        ),
                    );
            },
            onNetworkError: () => {
                if (currentRequest)
                    setError(
                        translateRef.current(
                            'The unsaved page could not be restored. Review the saved draft.',
                        ),
                    );
                return false;
            },
            onFinish: () => {
                if (currentRequest) setRestoring(false);
            },
        });
        return () => {
            currentRequest = false;
            cancel?.();
        };
    }, [active.id, capabilities.manage, key, member, organization.id]);

    useEffect(() => {
        if (!dirty || !capabilities.manage || restoring) return;
        const retain = () => {
            const retained = remember(key, { page: draft, base: baseSerial });
            setStored(retained);
            return retained;
        };
        const removeGuard = router.on('before', ({ detail: { visit } }) => {
            if (visit.prefetch) return;
            const approved = confirmation.current;
            confirmation.current = null;
            if (
                isAllowedEditorVisit(
                    visit,
                    window.location.origin,
                    base,
                    active.id,
                    approved,
                )
            )
                return;
            const retained = retain();
            if (
                !window.confirm(
                    t(
                        retained
                            ? 'Leave without saving? Your edits are kept in this tab.'
                            : 'Leave without saving? Your edits may be lost.',
                    ),
                )
            )
                return false;
        });
        const protectUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        const retainForHistory = () => {
            if (!retain()) {
                parkedHistoryDraft = {
                    scope: {
                        user: member,
                        organization: organization.id,
                        page: active.id,
                    },
                    page: draft,
                    base: baseSerial,
                };
            }
        };
        window.addEventListener('beforeunload', protectUnload);
        window.addEventListener('popstate', retainForHistory);
        return () => {
            removeGuard();
            window.removeEventListener('beforeunload', protectUnload);
            window.removeEventListener('popstate', retainForHistory);
        };
    }, [
        active.id,
        base,
        baseSerial,
        capabilities.manage,
        dirty,
        draft,
        key,
        member,
        organization.id,
        restoring,
        t,
    ]);

    const chosen =
        draft.blocks.find((b) => b.id === selected) ?? draft.blocks[0];
    const info = (item: BuilderBlock) =>
        template?.parts.find((b) => b.id === item.section || b.id === item.id);
    const native = chosen ? info(chosen) : undefined;
    const source = native?.edit
        ? entries.find((e) => e.kind === native.edit || e.id === native.edit)
              ?.published
        : undefined;
    const label = (item: BuilderBlock) => {
        const section = info(item);
        return section
            ? t(section.name)
            : item[lang].title ||
                  item.en.title ||
                  t(
                      item.kind === 'built-in'
                          ? 'Section'
                          : tools[item.kind].name,
                  );
    };
    const status = dirty
        ? 'Unsaved changes'
        : published
          ? 'Published'
          : live
            ? 'Draft changes'
            : 'Draft';
    const publishReady = draft.blocks.some((b) => b.visible);
    const nativePreview = active.publicHome === true || !!active.publicSlug;
    const untitled = t('Untitled page');
    const liveTitle = draft.title[lang] || draft.title.en || untitled;
    const liveUrl = (l: Lang) => {
        if (active.publicSlug)
            return `/${l}/page/?slug=${encodeURIComponent(active.publicSlug)}`;
        // Public routes are /{lang}/{path}/ (see routes/web.php), not the
        // internal /site/{org}/{locale-tag}/ form.
        const path = active.path.replace(/^\/|\/$/g, '');
        return path ? `/${l}/${path}/` : `/${l}/`;
    };

    const pageLink = (page: BuilderPage) => {
        if (page.publicSlug)
            return `/en/page/?slug=${encodeURIComponent(page.publicSlug)}`;
        if (active.publicSlug) {
            const target = templates.find((item) => item.id === page.template);
            if (target) return target.path ? `/en/${target.path}/` : '/en/';
        }
        return '/' + page.path.replace(/^\//, '');
    };

    const pageLinks = all
        .filter((p) => p.live !== null)
        .map((p) => ({
            href: pageLink(p),
            en: p.summary.en.title || p.draft?.title.en || p.path,
            fr: p.summary.fr.title || p.draft?.title.fr || p.path,
        }));

    function change(next: BuilderLayout) {
        setError('');
        latestDraft.current = next;
        setDraft(next);
        setStored(
            remember(
                key,
                serial(next) === serial(saved)
                    ? null
                    : { page: next, base: baseSerial },
            ),
        );
    }

    function changeBlock(item: BuilderBlock, values: Partial<BuilderBlock>) {
        change({
            ...draft,
            blocks: draft.blocks.map((b) =>
                b.id === item.id ? { ...b, ...values } : b,
            ),
        });
    }

    function focusBlock(id: string) {
        setSelected(id);
        setTab('copy');
        if (!inspectorOpen) setPrefs({ inspector: true });
        requestAnimationFrame(() => {
            const element = inspector.current;
            if (
                element &&
                (window.innerWidth < 985 ||
                    element.getBoundingClientRect().top < 64)
            )
                element.scrollIntoView({ block: 'start' });
        });
    }

    function move(from: number, to: number) {
        if (from < 0 || to < 0 || to >= draft.blocks.length || from === to)
            return;
        const next = draft.blocks.slice();
        next.splice(to, 0, ...next.splice(from, 1));
        change({ ...draft, blocks: next });
    }

    function insert(item: BuilderBlock, index = draft.blocks.length) {
        const next = draft.blocks.slice();
        next.splice(index, 0, item);
        change({ ...draft, blocks: next });
        if (addSection.current) addSection.current.open = false;
        focusBlock(item.id);
    }

    function duplicate(id: string) {
        const at = draft.blocks.findIndex((b) => b.id === id);
        const item = draft.blocks[at];
        if (!item || info(item) || draft.blocks.length >= 60) return;
        insert({ ...item, id: uid(), anchor: '' }, at + 1);
    }

    function nudge(id: string, direction: -1 | 1) {
        const at = draft.blocks.findIndex((b) => b.id === id);
        move(at, at + direction);
        setSelected(id);
    }

    function toggle(id: string) {
        const item = draft.blocks.find((b) => b.id === id);
        if (item) changeBlock(item, { visible: !item.visible });
    }

    function revertToPublished() {
        if (live) {
            change(live);
            setSelected(live.blocks[0]?.id ?? '');
        }
    }

    function persist(how: 'draft' | 'publish' | 'unpublish') {
        if (busy || stale) return;
        if (how !== 'unpublish') {
            if (!template && !draft.title.en.trim()) {
                setError(t('Enter the English page title.'));
                return;
            }
            if (how === 'publish' && !publishReady) {
                setError(t('Show at least one section before publishing.'));
                return;
            }
            for (const item of draft.blocks) {
                if (item.kind === 'built-in') continue;
                let problem = '';
                if (item.offerCode) {
                    if (
                        !canLinkOffer ||
                        item.kind !== 'callout' ||
                        item.href.trim() ||
                        !isPublishedOffer(item.offerCode)
                    )
                        problem = t(
                            'Choose an offer that is active and published in this catalogue.',
                        );
                } else if (item.href.trim() && !pageHref(item.href, lang))
                    problem = t(
                        'Enter a link beginning with /, # or https://.',
                    );
                else if (
                    item.kind === 'download' &&
                    item.href.trim() &&
                    !isPageDownloadAddress(item.href)
                )
                    problem = t(
                        'Choose a library file or enter an HTTPS address for a published document.',
                    );
                else if (how === 'publish' && item.visible) {
                    if (
                        item.kind === 'download' &&
                        (!item.href.trim() || !item.en.title.trim())
                    )
                        problem = t(
                            'Add an English document heading and choose a file before publishing.',
                        );
                    else if (
                        !!item.href.trim() !== !!item.en.action.trim() ||
                        (item.fr.action.trim() && !item.href.trim())
                    )
                        problem = t(
                            'Set both an English button label and a link, or clear both.',
                        );
                    else if (
                        !item.en.title.trim() &&
                        !item.en.text.trim() &&
                        !item.image &&
                        !item.media?.length &&
                        !item.en.action.trim()
                    )
                        problem = t(
                            'Add a heading, text, image or button to this section, or hide it before publishing.',
                        );
                }
                if (problem) {
                    focusBlock(item.id);
                    setLang('en');
                    setError(problem);
                    return;
                }
            }
        }

        setError('');
        setBusy(true);

        const endpoint =
            how === 'publish'
                ? `${base}/page-builder/pages/${active.id}/publish`
                : how === 'unpublish'
                  ? `${base}/page-builder/pages/${active.id}/unpublish`
                  : `${base}/page-builder/pages/${active.id}/draft`;

        const description = Object.fromEntries(
            (['en', 'fr'] as const)
                .filter(
                    (language) =>
                        descriptionOf(draft, language) !==
                        descriptionOf(saved, language),
                )
                .map((language) => [
                    language,
                    descriptionOf(draft, language) || null,
                ]),
        );
        const payload =
            how === 'unpublish'
                ? {}
                : {
                      title: template ? null : draft.title,
                      ...(active.template === 'custom' &&
                      Object.keys(description).length > 0
                          ? { description }
                          : {}),
                      blocks: draft.blocks.map((b) => ({
                          ...b,
                          section:
                              b.kind === 'built-in'
                                  ? (b.section ?? b.id)
                                  : null,
                      })),
                  };

        router.post(endpoint, payload, {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = page.props as typeof page.props & {
                    organization?: { id: number };
                    capabilities?: { manage: boolean };
                    view?: string;
                    pageBuilder?: PageBuilderProp;
                };
                const canonical = fresh.pageBuilder?.pages?.find(
                    (entry) => entry.id === active.id,
                )?.draft;
                if (
                    page.component !== 'publishing/index' ||
                    fresh.view !== 'pages' ||
                    String(fresh.auth?.user?.id ?? '') !== member ||
                    fresh.organization?.id !== organization.id ||
                    !fresh.capabilities?.manage ||
                    !canonical ||
                    canonical.id !== active.id
                ) {
                    setBusy(false);
                    return;
                }
                const result = reconcileSavedPage(
                    how === 'unpublish' ? saved : draft,
                    latestDraft.current,
                    canonical,
                    serial,
                );
                setBaseSerial(result.base);
                setDraft(result.page);
                setSavedPreviewRevision((revision) => revision + 1);
                setStored(
                    remember(
                        key,
                        serial(result.page) === result.base ? null : result,
                    ),
                );
                if (
                    parkedHistoryDraft &&
                    matchesScope(parkedHistoryDraft.scope, {
                        user: member,
                        organization: organization.id,
                        page: active.id,
                    })
                )
                    parkedHistoryDraft = null;
                setDialog('');
                setBusy(false);
            },
            onError: (errors) => {
                setBusy(false);
                setError(
                    Object.values(errors)[0] ??
                        t(
                            'Could not save your page. Check the workspace notice and retry.',
                        ),
                );
            },
        });
    }

    function reset() {
        setDialog('');
        setError('');
        setBaseSerial(serial(saved));
        setStored(remember(key, null));
        if (
            parkedHistoryDraft &&
            matchesScope(parkedHistoryDraft.scope, {
                user: member,
                organization: organization.id,
                page: active.id,
            })
        )
            parkedHistoryDraft = null;
        setDraft(saved);
        setSelected(saved.blocks[0]?.id ?? '');
        setTab('copy');
    }

    const field = (k: keyof PageCopy) => {
        if (!chosen) return null;
        const text = chosen[lang][k];
        const onValue = (v: string) =>
            changeBlock(chosen, { [lang]: { ...chosen[lang], [k]: v } });
        const placeholder = native
            ? t('Use the original text')
            : lang === 'fr'
              ? chosen.en[k]
              : k === 'title'
                ? t('What should the visitor know?')
                : '';
        return (
            <label>
                {t(fieldNames[k])}
                {k === 'text' ? (
                    <textarea
                        aria-label={t(fieldNames[k])}
                        lang={lang}
                        rows={5}
                        value={text}
                        maxLength={8000}
                        placeholder={placeholder}
                        onChange={(e) => onValue(e.target.value)}
                    />
                ) : (
                    <input
                        aria-label={t(fieldNames[k])}
                        lang={lang}
                        value={text}
                        maxLength={250}
                        placeholder={placeholder}
                        onChange={(e) => onValue(e.target.value)}
                    />
                )}
            </label>
        );
    };

    function switchPage(id: string) {
        router.get(base, { view: 'pages', page: id });
    }

    function cancelSwitch() {
        setSwitchTarget(null);
        requestAnimationFrame(() => {
            pagePicker.current
                ?.querySelector<HTMLButtonElement>(
                    'button[aria-haspopup=listbox]',
                )
                ?.focus();
        });
    }

    function choosePage(id: string) {
        if (id === active.id) return;
        if (dirty) {
            setStored(remember(key, { page: draft, base: baseSerial }));
            setSwitchTarget(id);
        } else {
            switchPage(id);
        }
    }

    const appLang = locale.startsWith('fr') ? 'fr' : 'en';
    const pageTitle = (item: BuilderPage) => {
        const title =
            item.draft?.title[appLang] ||
            item.summary[appLang].title ||
            item.draft?.title.en ||
            item.summary.en.title;
        return title || (item.template === 'home' ? t('Homepage') : item.path);
    };

    const layoutControls = chosen ? (
        <>
            {' '}
            <h4>{t('Layout')}</h4>
            <Slider
                label={t('Section spacing')}
                min={0}
                max={2}
                step={1}
                largeStep={1}
                value={['compact', 'normal', 'spacious'].indexOf(
                    chosen.spacing,
                )}
                marks={[0, 1, 2]}
                format={(v) => t(['Compact', 'Normal', 'Spacious'][v])}
                onChange={(v) =>
                    changeBlock(chosen, {
                        spacing: (['compact', 'normal', 'spacious'] as const)[
                            v
                        ],
                    })
                }
            />
            <div className="pg-field">
                <span id="pg-align">{t('Text alignment')}</span>
                <div
                    className="pg-tabs pg-mode"
                    role="group"
                    aria-labelledby="pg-align"
                >
                    {(
                        [
                            ['start', 'Left'],
                            ['center', 'Centred'],
                        ] as const
                    ).map(([value, name]) => (
                        <button
                            type="button"
                            key={value}
                            aria-pressed={chosen.align === value}
                            onClick={() =>
                                changeBlock(chosen, {
                                    align: value,
                                })
                            }
                        >
                            {t(name)}
                        </button>
                    ))}
                </div>
            </div>
        </>
    ) : null;
    if (restoring) {
        return (
            <section
                className="pg pg-studio"
                aria-busy="true"
                aria-label={t('Page builder')}
            >
                <p>{t('Checking saved page before restoring edits…')}</p>
            </section>
        );
    }

    return (
        <section
            className="pg pg-studio"
            aria-label={t('Page builder')}
            data-workspace="publishing"
        >
            <header className="pg-entry">
                <span className="v-icon-tile" aria-hidden="true">
                    <LayoutPanelTop size={22} />
                </span>
                <div className="pg-entry-context">
                    <div className="pg-entry-title">
                        <h2 className="sr-only">{pageTitle(active)}</h2>
                        <span
                            className={
                                'pg-badge' +
                                (published
                                    ? ' pg-live'
                                    : dirty
                                      ? ' pg-dirty'
                                      : '')
                            }
                            role="status"
                        >
                            {published ? (
                                <Check size={14} aria-hidden="true" />
                            ) : (
                                <FilePenLine size={13} aria-hidden="true" />
                            )}
                            {t(status)}
                        </span>
                    </div>
                    <div className="pg-entry-picker" ref={pagePicker}>
                        <Combobox
                            label={t('Select page')}
                            value={active.id}
                            options={all.map((item) => ({
                                label: `${pageTitle(item)} · ${item.path}`,
                                value: item.id,
                            }))}
                            onChange={choosePage}
                            required
                        />
                    </div>
                </div>
                <div className="pg-entry-actions">
                    {!template && capabilities.manage && (
                        <button
                            type="button"
                            className="pg-action"
                            onClick={() => setDialog('page-settings')}
                        >
                            <Settings size={15} /> {t('Page settings')}
                        </button>
                    )}
                    {live && (
                        <a
                            className="pg-action"
                            href={liveUrl(lang)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            {t('View live')}{' '}
                            <ExternalLink size={14} aria-hidden="true" />
                        </a>
                    )}
                    {capabilities.manage && (
                        <Button
                            type="button"
                            onClick={() => setDialog('preview')}
                        >
                            <Eye size={16} aria-hidden="true" />{' '}
                            {t('Live preview')}
                        </Button>
                    )}
                    {capabilities.manage && creationState === 'ready' && (
                        <Button
                            type="button"
                            disabled={busy}
                            onClick={() => {
                                if (dirty) {
                                    const retained = remember(key, {
                                        page: draft,
                                        base: baseSerial,
                                    });
                                    setStored(retained);
                                    if (
                                        !window.confirm(
                                            t(
                                                retained
                                                    ? 'Leave without saving? Your edits are kept in this tab.'
                                                    : 'Leave without saving? Your edits may be lost.',
                                            ),
                                        )
                                    )
                                        return;
                                    confirmation.current = { kind: 'create' };
                                }
                                setDialog('create');
                            }}
                        >
                            <Plus size={17} aria-hidden="true" />{' '}
                            {t('New page')}
                        </Button>
                    )}
                </div>
            </header>
            <div className="pg-workbench">
                <SplitPane
                    id="page-builder-outline"
                    className="pg-outline-split"
                    defaultSize={22}
                    min={16}
                    max={34}
                    stackBelow={760}
                    startLabel={t('Page outline')}
                    endLabel={t('Canvas and section editor')}
                    collapsibleStart
                    startCollapsed={!outlineOpen}
                    onStartCollapsedChange={(collapsed) =>
                        setPrefs({ outline: !collapsed })
                    }
                    start={
                        <div className="pg-panel pg-left">
                            <div className="pg-heading">
                                <span>
                                    <Layers3 size={17} />
                                    {t('Page outline')}
                                </span>
                                <small className="sr-only">
                                    {tc(
                                        ':count visible section|:count visible sections',
                                        draft.blocks.filter((b) => b.visible)
                                            .length,
                                    )}
                                </small>
                                <button
                                    type="button"
                                    className="pg-tool pg-collapse"
                                    title={t('Collapse outline')}
                                    aria-label={t('Collapse outline')}
                                    onClick={() => setPrefs({ outline: false })}
                                >
                                    <PanelLeftClose size={17} />
                                </button>
                            </div>
                            <div className="pg-outline">
                                {draft.blocks.map((item, i) => {
                                    const title = label(item);
                                    const Icon =
                                        item.kind === 'built-in'
                                            ? (nativeIcons[
                                                  item.section ?? ''
                                              ] ?? PanelTop)
                                            : tools[item.kind].icon;
                                    return (
                                        <div
                                            key={item.id}
                                            className={
                                                'pg-row' +
                                                (item.id === chosen?.id
                                                    ? ' pg-on'
                                                    : '') +
                                                (item.visible
                                                    ? ''
                                                    : ' pg-off') +
                                                (drag === item.id
                                                    ? ' pg-dragging'
                                                    : '') +
                                                (indicator === item.id
                                                    ? ' pg-over'
                                                    : '')
                                            }
                                            draggable
                                            onDragStart={(e) => {
                                                setDrag(item.id);
                                                e.dataTransfer.setData(
                                                    'text/plain',
                                                    item.id,
                                                );
                                                e.dataTransfer.effectAllowed =
                                                    'move';
                                            }}
                                            onDragOver={(e) => {
                                                if (drag && drag !== item.id) {
                                                    e.preventDefault();
                                                    setIndicator(item.id);
                                                }
                                            }}
                                            onDragEnd={() => {
                                                setDrag('');
                                                setIndicator('');
                                            }}
                                            onDrop={(e) => {
                                                e.preventDefault();
                                                move(
                                                    draft.blocks.findIndex(
                                                        (b) => b.id === drag,
                                                    ),
                                                    i,
                                                );
                                                setDrag('');
                                                setIndicator('');
                                            }}
                                        >
                                            <span
                                                className="pg-grip"
                                                aria-hidden="true"
                                                title={t('Drag to reorder')}
                                            >
                                                <GripVertical size={15} />
                                            </span>
                                            <button
                                                type="button"
                                                className="pg-item"
                                                aria-label={t('Edit :title', {
                                                    title,
                                                })}
                                                aria-pressed={
                                                    item.id === chosen?.id
                                                }
                                                aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
                                                onClick={() =>
                                                    focusBlock(item.id)
                                                }
                                                onKeyDown={(e) => {
                                                    if (
                                                        e.altKey &&
                                                        (e.key === 'ArrowUp' ||
                                                            e.key ===
                                                                'ArrowDown')
                                                    ) {
                                                        e.preventDefault();
                                                        nudge(
                                                            item.id,
                                                            e.key === 'ArrowUp'
                                                                ? -1
                                                                : 1,
                                                        );
                                                        requestAnimationFrame(
                                                            () =>
                                                                document
                                                                    .querySelector<HTMLElement>(
                                                                        '.pg-on .pg-item',
                                                                    )
                                                                    ?.focus(),
                                                        );
                                                    }
                                                }}
                                            >
                                                <span
                                                    className="pg-outline-icon"
                                                    title={t(
                                                        item.kind === 'built-in'
                                                            ? 'Template section'
                                                            : tools[item.kind]
                                                                  .name,
                                                    )}
                                                >
                                                    <Icon size={16} />
                                                </span>
                                                <span
                                                    className="pg-item-description"
                                                    title={title}
                                                >
                                                    <strong>{title}</strong>
                                                </span>
                                            </button>
                                            <div
                                                className="pg-row-tools"
                                                role="group"
                                                aria-label={t(
                                                    'Actions for :title',
                                                    {
                                                        title,
                                                    },
                                                )}
                                            >
                                                <button
                                                    type="button"
                                                    className="pg-tool"
                                                    title={t(
                                                        item.visible
                                                            ? 'Hide :title'
                                                            : 'Show :title',
                                                        { title },
                                                    )}
                                                    aria-label={t(
                                                        item.visible
                                                            ? 'Hide :title'
                                                            : 'Show :title',
                                                        { title },
                                                    )}
                                                    aria-pressed={item.visible}
                                                    onClick={() =>
                                                        toggle(item.id)
                                                    }
                                                >
                                                    {item.visible ? (
                                                        <Eye size={15} />
                                                    ) : (
                                                        <EyeOff size={15} />
                                                    )}
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                            <details ref={addSection} className="pg-add">
                                <summary>
                                    <Plus size={16} /> {t('Add a section')}
                                </summary>
                                <div className="pg-add-menu">
                                    {actionTypes.map((k) => {
                                        const Icon = tools[k].icon;
                                        return (
                                            <button
                                                key={k}
                                                className="pg-add-choice"
                                                type="button"
                                                disabled={
                                                    draft.blocks.length >= 60
                                                }
                                                onClick={() =>
                                                    insert(
                                                        k === 'download'
                                                            ? {
                                                                  ...block(k),
                                                                  ...downloadFields(),
                                                                  section: null,
                                                              }
                                                            : {
                                                                  ...block(k),
                                                                  section: null,
                                                              },
                                                    )
                                                }
                                                aria-label={t(
                                                    'Add section: :section',
                                                    {
                                                        section: t(
                                                            tools[k].name,
                                                        ),
                                                    },
                                                )}
                                            >
                                                <Icon size={16} />
                                                <span>{t(tools[k].name)}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </details>
                            <div className="pg-bottom">
                                <Link
                                    className="pg-action"
                                    href={base + '?view=menus'}
                                >
                                    <Link2 size={15} /> {t('Menu builder')}{' '}
                                    <ArrowUpRight size={14} />
                                </Link>
                                {template && (
                                    <button
                                        type="button"
                                        className="pg-action"
                                        onClick={() => setDialog('reset')}
                                    >
                                        <RotateCcw size={14} />
                                        {t('Reset layout')}
                                    </button>
                                )}
                            </div>
                        </div>
                    }
                    end={
                        <SplitPane
                            id="page-builder-inspector"
                            className="pg-split"
                            defaultSize={62}
                            min={45}
                            max={72}
                            stackBelow={730}
                            collapsibleEnd
                            endCollapsed={!inspectorOpen}
                            onEndCollapsedChange={(collapsed) =>
                                setPrefs({ inspector: !collapsed })
                            }
                            startLabel={t('Canvas')}
                            endLabel={t('Section editor')}
                            start={
                                <div className="pg-panel pg-canvas">
                                    <div className="pg-heading pg-canvas-toolbar">
                                        <div
                                            role="group"
                                            className="pg-tabs"
                                            aria-label={t('Canvas view')}
                                        >
                                            <button
                                                type="button"
                                                aria-pressed={!focusCanvas}
                                                onClick={() =>
                                                    setFocusCanvas(false)
                                                }
                                            >
                                                {t('Page')}
                                            </button>
                                            <button
                                                type="button"
                                                aria-pressed={focusCanvas}
                                                disabled={
                                                    !chosen || !nativePreview
                                                }
                                                onClick={() =>
                                                    setFocusCanvas(true)
                                                }
                                            >
                                                {t('Focus section')}
                                            </button>
                                        </div>
                                        <span className="sr-only">
                                            <Monitor size={17} />
                                            {t('Canvas')}
                                            <HelpTip label={t('Canvas')}>
                                                {t(
                                                    'A live layout of this page at the chosen width. Click a section to edit it. Alt+Up and Alt+Down move the selected section. Preview shows the page on the website itself.',
                                                )}
                                            </HelpTip>
                                        </span>
                                        <div
                                            className="pg-tabs pg-devices"
                                            role="group"
                                            aria-label={t('Canvas width')}
                                        >
                                            {(
                                                [
                                                    [
                                                        'desktop',
                                                        'Desktop',
                                                        Monitor,
                                                    ],
                                                    [
                                                        'tablet',
                                                        'Tablet',
                                                        Tablet,
                                                    ],
                                                    [
                                                        'mobile',
                                                        'Mobile',
                                                        Smartphone,
                                                    ],
                                                ] as const
                                            ).map(([id, name, DeviceIcon]) => (
                                                <button
                                                    type="button"
                                                    key={id}
                                                    aria-pressed={device === id}
                                                    aria-label={t(name)}
                                                    title={t(name)}
                                                    onClick={() =>
                                                        setPrefs({ device: id })
                                                    }
                                                >
                                                    <DeviceIcon size={15} />
                                                    <span>{t(name)}</span>
                                                </button>
                                            ))}
                                        </div>
                                        <div className="pg-canvas-zoom">
                                            <Combobox
                                                label={t('Canvas zoom')}
                                                value={zoom}
                                                onChange={(value) => {
                                                    if (
                                                        [
                                                            'fit',
                                                            '50',
                                                            '75',
                                                            '100',
                                                        ].includes(value)
                                                    )
                                                        setZoom(
                                                            value as CanvasZoom,
                                                        );
                                                }}
                                                options={[
                                                    {
                                                        value: 'fit',
                                                        label: t('Fit'),
                                                    },
                                                    {
                                                        value: '50',
                                                        label: '50%',
                                                    },
                                                    {
                                                        value: '75',
                                                        label: '75%',
                                                    },
                                                    {
                                                        value: '100',
                                                        label: '100%',
                                                    },
                                                ]}
                                            />
                                        </div>
                                    </div>
                                    {focusCanvas && (
                                        <div className="pg-focus-line">
                                            <span>{t('Focused section')}</span>{' '}
                                            <button
                                                type="button"
                                                className="pg-action"
                                                onClick={() =>
                                                    setFocusCanvas(false)
                                                }
                                            >
                                                {t('Back to page')}
                                            </button>
                                        </div>
                                    )}
                                    <PageCanvas
                                        key={
                                            nativePreview
                                                ? liveUrl(lang)
                                                : `${active.id}-${lang}-${active.updated ?? ''}-${savedPreviewRevision}`
                                        }
                                        url={
                                            nativePreview
                                                ? liveUrl(lang)
                                                : `${base}/page-builder/pages/${active.id}/preview?lang=${lang}&view=canvas`
                                        }
                                        draft={
                                            nativePreview ? draft : undefined
                                        }
                                        selectedId={chosen?.id ?? ''}
                                        focus={focusCanvas && nativePreview}
                                        device={device}
                                        zoom={zoom}
                                        onSelect={focusBlock}
                                    />
                                </div>
                            }
                            end={
                                <div
                                    className="pg-panel pg-inspector"
                                    ref={inspector}
                                    data-open={inspectorOpen}
                                >
                                    <div className="pg-heading">
                                        <span>
                                            <FilePenLine size={17} />
                                            <span className="pg-label">
                                                {t('Section editor')}
                                            </span>
                                            <HelpTip
                                                label={t('Section editor')}
                                            >
                                                {native
                                                    ? t(
                                                          'Leave fields empty to keep the original wording. Use the outline to move or hide this section and preview the result.',
                                                      )
                                                    : t(
                                                          'Separate paragraphs with a blank line. Start each list item with a hyphen and a space. Empty French fields use the English version.',
                                                      )}
                                            </HelpTip>
                                        </span>
                                        <button
                                            type="button"
                                            className="pg-tool pg-collapse"
                                            aria-expanded={inspectorOpen}
                                            aria-label={
                                                inspectorOpen
                                                    ? t(
                                                          'Collapse section editor',
                                                      )
                                                    : t('Expand section editor')
                                            }
                                            title={
                                                inspectorOpen
                                                    ? t(
                                                          'Collapse section editor',
                                                      )
                                                    : t('Expand section editor')
                                            }
                                            onClick={() =>
                                                setPrefs({
                                                    inspector: !inspectorOpen,
                                                })
                                            }
                                        >
                                            {inspectorOpen ? (
                                                <PanelRightClose size={17} />
                                            ) : (
                                                <PanelRightOpen size={17} />
                                            )}
                                        </button>
                                    </div>
                                    {chosen ? (
                                        <div className="pg-editor">
                                            <div className="pg-edit-title">
                                                <h3>{label(chosen)}</h3>
                                                {!native && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            className="pg-tool"
                                                            title={t(
                                                                'Duplicate section',
                                                            )}
                                                            aria-label={t(
                                                                'Duplicate section',
                                                            )}
                                                            disabled={
                                                                draft.blocks
                                                                    .length >=
                                                                60
                                                            }
                                                            onClick={() =>
                                                                duplicate(
                                                                    chosen.id,
                                                                )
                                                            }
                                                        >
                                                            <Copy size={16} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="pg-tool"
                                                            title={t(
                                                                'Remove section',
                                                            )}
                                                            aria-label={t(
                                                                'Remove section',
                                                            )}
                                                            onClick={() =>
                                                                setDialog(
                                                                    'remove',
                                                                )
                                                            }
                                                        >
                                                            <Trash2 size={16} />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                            <div className="pg-edit-language">
                                                <CmsLocalePicker
                                                    value={lang}
                                                    locales={locales}
                                                    onChange={setLang}
                                                    showSummary
                                                />
                                            </div>
                                            <TabList
                                                id="pg-section"
                                                label={t('Section options')}
                                                className="pg-section-tabs"
                                                attached
                                                value={tab}
                                                onChange={setTab}
                                                items={[
                                                    {
                                                        id: 'copy',
                                                        label: t('Content'),
                                                        panelId:
                                                            'pg-section-panel',
                                                    },
                                                    ...(!native
                                                        ? [
                                                              {
                                                                  id: 'style' as const,
                                                                  label: t(
                                                                      'Design',
                                                                  ),
                                                                  panelId:
                                                                      'pg-section-panel',
                                                              },
                                                          ]
                                                        : []),
                                                    {
                                                        id: 'settings',
                                                        label: t('Settings'),
                                                        panelId:
                                                            'pg-section-panel',
                                                    },
                                                ]}
                                            />
                                            <div
                                                id="pg-section-panel"
                                                role="tabpanel"
                                                aria-labelledby={
                                                    'pg-section-tab-' + tab
                                                }
                                                className="pg-section-panel"
                                            >
                                                {!chosen.visible &&
                                                    tab !== 'settings' && (
                                                        <p className="pg-warning">
                                                            {t(
                                                                'Hidden on the website.',
                                                            )}{' '}
                                                            <button
                                                                type="button"
                                                                className="pg-action"
                                                                onClick={() =>
                                                                    changeBlock(
                                                                        chosen,
                                                                        {
                                                                            visible: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    'Show section',
                                                                )}
                                                            </button>
                                                        </p>
                                                    )}
                                                {tab === 'settings' ||
                                                (native && tab !== 'copy') ? (
                                                    <div className="pg-form pg-flush pg-settings">
                                                        <h4>
                                                            {t('Visibility')}
                                                        </h4>
                                                        <button
                                                            type="button"
                                                            className="pg-switch"
                                                            role="switch"
                                                            aria-checked={
                                                                chosen.visible
                                                            }
                                                            onClick={() =>
                                                                toggle(
                                                                    chosen.id,
                                                                )
                                                            }
                                                        >
                                                            {chosen.visible ? (
                                                                <Eye
                                                                    size={16}
                                                                />
                                                            ) : (
                                                                <EyeOff
                                                                    size={16}
                                                                />
                                                            )}
                                                            <span>
                                                                {chosen.visible
                                                                    ? t(
                                                                          'Shown on the website',
                                                                      )
                                                                    : t(
                                                                          'Hidden from the website',
                                                                      )}
                                                            </span>
                                                            <i aria-hidden="true" />
                                                        </button>
                                                        {native &&
                                                            layoutControls}
                                                        <h4>
                                                            {t(
                                                                'Section position',
                                                            )}
                                                        </h4>
                                                        <div className="pg-order">
                                                            <button
                                                                type="button"
                                                                className="pg-button"
                                                                disabled={
                                                                    draft.blocks.indexOf(
                                                                        chosen,
                                                                    ) === 0
                                                                }
                                                                onClick={() =>
                                                                    nudge(
                                                                        chosen.id,
                                                                        -1,
                                                                    )
                                                                }
                                                            >
                                                                <ArrowUp
                                                                    size={15}
                                                                />
                                                                {t('Move up')}
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className="pg-button"
                                                                disabled={
                                                                    draft.blocks.indexOf(
                                                                        chosen,
                                                                    ) ===
                                                                    draft.blocks
                                                                        .length -
                                                                        1
                                                                }
                                                                onClick={() =>
                                                                    nudge(
                                                                        chosen.id,
                                                                        1,
                                                                    )
                                                                }
                                                            >
                                                                <ArrowDown
                                                                    size={15}
                                                                />
                                                                {t('Move down')}
                                                            </button>
                                                        </div>
                                                        <label>
                                                            {t('Link anchor')}
                                                            <input
                                                                value={
                                                                    chosen.anchor
                                                                }
                                                                maxLength={40}
                                                                placeholder={t(
                                                                    'for example: pricing',
                                                                )}
                                                                onChange={(e) =>
                                                                    changeBlock(
                                                                        chosen,
                                                                        {
                                                                            anchor: e.target.value
                                                                                .toLowerCase()
                                                                                .replace(
                                                                                    /[^a-z0-9-]+/g,
                                                                                    '-',
                                                                                )
                                                                                .replace(
                                                                                    /^[^a-z]+/,
                                                                                    '',
                                                                                ),
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                            <small>
                                                                {t(
                                                                    'Lets a button link straight to this section:',
                                                                )}{' '}
                                                                {liveUrl(lang)}#
                                                                {chosen.anchor ||
                                                                    'anchor'}
                                                            </small>
                                                            {chosen.anchor && (
                                                                <button
                                                                    type="button"
                                                                    className="pg-action"
                                                                    onClick={() => {
                                                                        void navigator.clipboard
                                                                            ?.writeText(
                                                                                liveUrl(
                                                                                    lang,
                                                                                ) +
                                                                                    '#' +
                                                                                    chosen.anchor,
                                                                            )
                                                                            .catch(
                                                                                () =>
                                                                                    setError(
                                                                                        t(
                                                                                            'Could not copy the link.',
                                                                                        ),
                                                                                    ),
                                                                            );
                                                                    }}
                                                                >
                                                                    <Copy
                                                                        size={
                                                                            14
                                                                        }
                                                                    />
                                                                    {t(
                                                                        'Copy link',
                                                                    )}
                                                                </button>
                                                            )}
                                                        </label>
                                                        <p className="pg-canvas-notice">
                                                            {t(
                                                                'Section visibility does not publish your draft.',
                                                            )}
                                                        </p>
                                                    </div>
                                                ) : native ? (
                                                    <div className="pg-form pg-flush">
                                                        {source && (
                                                            <div className="pg-spot">
                                                                <img
                                                                    src={imageURL(
                                                                        source.image,
                                                                        true,
                                                                    )}
                                                                    alt=""
                                                                />
                                                                <div>
                                                                    <small>
                                                                        {t(
                                                                            'Published content',
                                                                        )}
                                                                    </small>
                                                                    <strong>
                                                                        {
                                                                            source[
                                                                                lang
                                                                            ]
                                                                                .title
                                                                        }
                                                                    </strong>
                                                                    <p>
                                                                        {
                                                                            source[
                                                                                lang
                                                                            ]
                                                                                .summary
                                                                        }
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        )}
                                                        {chosen.section ===
                                                            'hero' && (
                                                            <MediaField
                                                                label={
                                                                    chosen.section ===
                                                                    'hero'
                                                                        ? t(
                                                                              'Choose hero images',
                                                                          )
                                                                        : t(
                                                                              'Choose images',
                                                                          )
                                                                }
                                                                multiple
                                                                value={
                                                                    chosen.media
                                                                }
                                                                onChange={(
                                                                    media,
                                                                ) =>
                                                                    changeBlock(
                                                                        chosen,
                                                                        {
                                                                            media,
                                                                            image: '',
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {native.marker &&
                                                            field('marker')}
                                                        {native.title &&
                                                            field('title')}
                                                        {native.text &&
                                                            field('text')}
                                                        {native.edit && (
                                                            <div className="pg-linked">
                                                                <p>
                                                                    {native.edit ===
                                                                    'offers'
                                                                        ? t(
                                                                              'The same offers appear in service details and project briefs.',
                                                                          )
                                                                        : t(
                                                                              'This section uses shared website content. Edit the source to update every page that uses it.',
                                                                          )}
                                                                </p>
                                                                <button
                                                                    type="button"
                                                                    className="pg-action"
                                                                    onClick={() => {
                                                                        if (
                                                                            native.edit ===
                                                                            'offers'
                                                                        ) {
                                                                            router.get(
                                                                                `/work/${organization.slug}/catalogue`,
                                                                            );
                                                                            return;
                                                                        }
                                                                        const target =
                                                                            entries.find(
                                                                                (
                                                                                    e,
                                                                                ) =>
                                                                                    e.kind ===
                                                                                        native.edit ||
                                                                                    e.id ===
                                                                                        native.edit,
                                                                            );
                                                                        router.get(
                                                                            base,
                                                                            target &&
                                                                                native.edit !==
                                                                                    'cms'
                                                                                ? {
                                                                                      open: target.id,
                                                                                  }
                                                                                : {},
                                                                        );
                                                                    }}
                                                                >
                                                                    {native.edit ===
                                                                    'offers'
                                                                        ? t(
                                                                              'View offers',
                                                                          )
                                                                        : t(
                                                                              'Edit shared content',
                                                                          )}
                                                                    <ArrowUpRight
                                                                        size={
                                                                            15
                                                                        }
                                                                    />
                                                                </button>
                                                            </div>
                                                        )}
                                                        {!native.edit &&
                                                            !native.marker &&
                                                            !native.title &&
                                                            !native.text && (
                                                                <p>
                                                                    {t(
                                                                        'Use the outline to hide this section or move it. Preview to check the result.',
                                                                    )}
                                                                </p>
                                                            )}
                                                    </div>
                                                ) : tab === 'copy' ? (
                                                    <div className="pg-form pg-flush">
                                                        {chosen.kind ===
                                                            'download' && (
                                                            <div className="pg-choice-field">
                                                                <span>
                                                                    {t(
                                                                        'Document',
                                                                    )}
                                                                </span>
                                                                <Combobox
                                                                    label={t(
                                                                        'Document',
                                                                    )}
                                                                    value={
                                                                        downloads.find(
                                                                            (
                                                                                file,
                                                                            ) =>
                                                                                downloadPath(
                                                                                    file,
                                                                                    'en',
                                                                                ) ===
                                                                                chosen.href,
                                                                        )?.id ??
                                                                        ''
                                                                    }
                                                                    options={[
                                                                        {
                                                                            value: '',
                                                                            label: t(
                                                                                'Custom HTTPS link',
                                                                            ),
                                                                        },
                                                                        ...downloads.map(
                                                                            (
                                                                                file,
                                                                            ) => ({
                                                                                value: file.id,
                                                                                label: `${file[lang].title} · ${file.format.toUpperCase()}`,
                                                                            }),
                                                                        ),
                                                                    ]}
                                                                    onChange={(
                                                                        value,
                                                                    ) => {
                                                                        const file =
                                                                            downloads.find(
                                                                                (
                                                                                    f,
                                                                                ) =>
                                                                                    f.id ===
                                                                                    value,
                                                                            );
                                                                        changeBlock(
                                                                            chosen,
                                                                            file
                                                                                ? downloadFields(
                                                                                      file,
                                                                                  )
                                                                                : {
                                                                                      href: '',
                                                                                  },
                                                                        );
                                                                    }}
                                                                />
                                                                <small>
                                                                    {t(
                                                                        'Choosing a library file fills both languages and replaces this section’s copy. Visitors get the matching English, French or Arabic edition.',
                                                                    )}
                                                                </small>
                                                            </div>
                                                        )}
                                                        {chosen.kind ===
                                                            'feature' && (
                                                            <>
                                                                {' '}
                                                                <h4>
                                                                    {t('Image')}
                                                                </h4>
                                                                <MediaField
                                                                    label={
                                                                        chosen.section ===
                                                                        'hero'
                                                                            ? t(
                                                                                  'Choose hero images',
                                                                              )
                                                                            : t(
                                                                                  'Choose images',
                                                                              )
                                                                    }
                                                                    multiple
                                                                    value={
                                                                        chosen.media
                                                                    }
                                                                    onChange={(
                                                                        media,
                                                                    ) =>
                                                                        changeBlock(
                                                                            chosen,
                                                                            {
                                                                                media,
                                                                                image: '',
                                                                            },
                                                                        )
                                                                    }
                                                                />{' '}
                                                                {chosen.image &&
                                                                    !chosen
                                                                        .media
                                                                        ?.length && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                changeBlock(
                                                                                    chosen,
                                                                                    {
                                                                                        image: '',
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            {t(
                                                                                'Remove template image',
                                                                            )}
                                                                        </button>
                                                                    )}{' '}
                                                            </>
                                                        )}
                                                        {field('marker')}
                                                        {field('title')}
                                                        {field('text')}
                                                        {chosen.image ||
                                                        chosen.media?.length
                                                            ? field('alt')
                                                            : null}
                                                        {field('action')}
                                                        {chosen.kind ===
                                                            'callout' &&
                                                            canLinkOffer && (
                                                                <div className="pg-choice-field">
                                                                    <span>
                                                                        {t(
                                                                            'Catalogue offer',
                                                                        )}
                                                                    </span>
                                                                    <Combobox
                                                                        label={t(
                                                                            'Catalogue offer',
                                                                        )}
                                                                        value={
                                                                            chosen.offerCode ??
                                                                            ''
                                                                        }
                                                                        options={[
                                                                            {
                                                                                value: '',
                                                                                label: t(
                                                                                    'Use a regular link',
                                                                                ),
                                                                            },
                                                                            ...(chosen.offerCode &&
                                                                            !isPublishedOffer(
                                                                                chosen.offerCode,
                                                                            )
                                                                                ? [
                                                                                      {
                                                                                          value: chosen.offerCode,
                                                                                          label: t(
                                                                                              'Offer no longer available',
                                                                                          ),
                                                                                          disabled: true,
                                                                                      },
                                                                                  ]
                                                                                : []),
                                                                            ...publishedOffers.map(
                                                                                (
                                                                                    offer,
                                                                                ) => ({
                                                                                    value: offer.code,
                                                                                    label: offer[
                                                                                        lang
                                                                                    ],
                                                                                }),
                                                                            ),
                                                                        ]}
                                                                        onChange={(
                                                                            value,
                                                                        ) =>
                                                                            changeBlock(
                                                                                chosen,
                                                                                {
                                                                                    offerCode:
                                                                                        value ||
                                                                                        undefined,
                                                                                    ...(value
                                                                                        ? {
                                                                                              href: '',
                                                                                          }
                                                                                        : {}),
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                    <HelpTip
                                                                        label={t(
                                                                            'Catalogue offer',
                                                                        )}
                                                                    >
                                                                        {t(
                                                                            'Prefills the project brief using a published offer. The button hides if the offer is withdrawn.',
                                                                        )}
                                                                    </HelpTip>
                                                                </div>
                                                            )}
                                                        {!chosen.offerCode && (
                                                            <label>
                                                                {chosen.kind ===
                                                                'download'
                                                                    ? t(
                                                                          'File link',
                                                                      )
                                                                    : t(
                                                                          'Button link',
                                                                      )}
                                                                <input
                                                                    value={
                                                                        chosen.href
                                                                    }
                                                                    maxLength={
                                                                        1790
                                                                    }
                                                                    list={
                                                                        chosen.kind ===
                                                                        'download'
                                                                            ? undefined
                                                                            : 'pg-links'
                                                                    }
                                                                    placeholder={
                                                                        chosen.kind ===
                                                                        'download'
                                                                            ? 'https://example.org/guide.pdf'
                                                                            : '/en/contact/'
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        changeBlock(
                                                                            chosen,
                                                                            {
                                                                                href: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                                <small>
                                                                    {chosen.kind ===
                                                                    'download'
                                                                        ? t(
                                                                              'For a custom document, paste a public HTTPS link. All languages will use that file.',
                                                                          )
                                                                        : t(
                                                                              'Choose a page, enter a site path or paste an HTTPS link. Site links follow the visitor’s language.',
                                                                          )}
                                                                </small>
                                                            </label>
                                                        )}
                                                        <datalist id="pg-links">
                                                            {pageLinks.map(
                                                                (p) => (
                                                                    <option
                                                                        key={
                                                                            p.href
                                                                        }
                                                                        value={
                                                                            p.href
                                                                        }
                                                                    >
                                                                        {
                                                                            p[
                                                                                lang
                                                                            ]
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </datalist>
                                                    </div>
                                                ) : (
                                                    <div className="pg-form pg-flush">
                                                        <h4>
                                                            {t(
                                                                'Section background',
                                                            )}
                                                        </h4>
                                                        <div className="pg-swatches">
                                                            {(
                                                                [
                                                                    'paper',
                                                                    'soft',
                                                                    'ink',
                                                                    'gold',
                                                                ] as const
                                                            ).map((tone) => (
                                                                <button
                                                                    key={tone}
                                                                    type="button"
                                                                    data-tone={
                                                                        tone
                                                                    }
                                                                    aria-pressed={
                                                                        chosen.tone ===
                                                                        tone
                                                                    }
                                                                    onClick={() =>
                                                                        changeBlock(
                                                                            chosen,
                                                                            {
                                                                                tone,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <i />
                                                                    {t(
                                                                        {
                                                                            paper: 'Default',
                                                                            soft: 'Soft',
                                                                            ink: 'Ink',
                                                                            gold: 'Gold',
                                                                        }[tone],
                                                                    )}
                                                                </button>
                                                            ))}
                                                        </div>
                                                        <div className="pg-choice-field">
                                                            <span>
                                                                {t('Pattern')}
                                                            </span>
                                                            <Combobox
                                                                label={t(
                                                                    'Pattern',
                                                                )}
                                                                value={
                                                                    chosen.pattern
                                                                }
                                                                options={[
                                                                    {
                                                                        value: 'none',
                                                                        label: t(
                                                                            'Solid',
                                                                        ),
                                                                    },
                                                                    {
                                                                        value: 'grid',
                                                                        label: t(
                                                                            'Grid',
                                                                        ),
                                                                    },
                                                                    {
                                                                        value: 'lines',
                                                                        label: t(
                                                                            'Diagonal lines',
                                                                        ),
                                                                    },
                                                                    {
                                                                        value: 'dots',
                                                                        label: t(
                                                                            'Dots',
                                                                        ),
                                                                    },
                                                                ]}
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    changeBlock(
                                                                        chosen,
                                                                        {
                                                                            pattern:
                                                                                value as PageBlock['pattern'],
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                        <h4>
                                                            {t('Section icon')}
                                                        </h4>
                                                        <SectionIconPicker
                                                            value={chosen.icon}
                                                            onChange={(icon) =>
                                                                changeBlock(
                                                                    chosen,
                                                                    {
                                                                        icon,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        {chosen.kind !==
                                                            'feature' && (
                                                            <>
                                                                {' '}
                                                                <h4>
                                                                    {t('Image')}
                                                                </h4>
                                                                <MediaField
                                                                    label={
                                                                        chosen.section ===
                                                                        'hero'
                                                                            ? t(
                                                                                  'Choose hero images',
                                                                              )
                                                                            : t(
                                                                                  'Choose images',
                                                                              )
                                                                    }
                                                                    multiple
                                                                    value={
                                                                        chosen.media
                                                                    }
                                                                    onChange={(
                                                                        media,
                                                                    ) =>
                                                                        changeBlock(
                                                                            chosen,
                                                                            {
                                                                                media,
                                                                                image: '',
                                                                            },
                                                                        )
                                                                    }
                                                                />{' '}
                                                                {chosen.image &&
                                                                    !chosen
                                                                        .media
                                                                        ?.length && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                changeBlock(
                                                                                    chosen,
                                                                                    {
                                                                                        image: '',
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            {t(
                                                                                'Remove template image',
                                                                            )}
                                                                        </button>
                                                                    )}{' '}
                                                            </>
                                                        )}
                                                        {!!(
                                                            chosen.image ||
                                                            chosen.media?.length
                                                        ) && (
                                                            <div className="pg-choice-field">
                                                                <span>
                                                                    {t(
                                                                        'Image position',
                                                                    )}
                                                                </span>
                                                                <Combobox
                                                                    label={t(
                                                                        'Image position',
                                                                    )}
                                                                    value={
                                                                        chosen.flipped
                                                                            ? 'before'
                                                                            : 'after'
                                                                    }
                                                                    options={[
                                                                        {
                                                                            value: 'after',
                                                                            label: t(
                                                                                'After text',
                                                                            ),
                                                                        },
                                                                        {
                                                                            value: 'before',
                                                                            label: t(
                                                                                'Before text',
                                                                            ),
                                                                        },
                                                                    ]}
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        changeBlock(
                                                                            chosen,
                                                                            {
                                                                                flipped:
                                                                                    value ===
                                                                                    'before',
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            </div>
                                                        )}
                                                        {layoutControls}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="pg-editor">
                                            {t(
                                                'Choose a section type to start building this page.',
                                            )}
                                        </div>
                                    )}
                                </div>
                            }
                        />
                    }
                />
            </div>
            <div className="pg-panel pg-save">
                {!stored && dirty && (
                    <p className="pg-warning">
                        {t(
                            'Save this draft before leaving. Your browser could not retain edits.',
                        )}
                    </p>
                )}
                {error && (
                    <p className="pg-warning" role="alert">
                        {error}
                    </p>
                )}
                {stale && (
                    <p role="alert" className="pg-warning">
                        {t('Another editor changed this page.')}{' '}
                        <button
                            type="button"
                            className="pg-action"
                            onClick={reset}
                        >
                            {t('Load saved version')}
                        </button>{' '}
                        {t('or')}{' '}
                        <button
                            type="button"
                            className="pg-action"
                            onClick={() => {
                                setBaseSerial(serial(saved));
                                setStored(
                                    remember(key, {
                                        page: draft,
                                        base: serial(saved),
                                    }),
                                );
                            }}
                        >
                            {t('keep my edits')}
                        </button>
                    </p>
                )}
                <div className="pg-tools">
                    <span
                        className={
                            'pg-state' +
                            (status === 'Published' ? ' pg-live' : '')
                        }
                    >
                        {published ? (
                            <Check size={15} />
                        ) : (
                            <FilePenLine size={14} />
                        )}
                        {t(status)}
                    </span>
                    {dirty ? (
                        <button
                            type="button"
                            className="pg-action"
                            onClick={() => setDialog('discard')}
                        >
                            {t('Discard edits')}
                        </button>
                    ) : live && !template ? (
                        <button
                            type="button"
                            className="pg-action"
                            onClick={() => setDialog('unpublish')}
                        >
                            {t('Unpublish')}
                        </button>
                    ) : null}
                    {live && !published && (
                        <button
                            type="button"
                            className="pg-action"
                            onClick={revertToPublished}
                        >
                            <Undo2 size={14} />
                            {t('Revert to published')}
                        </button>
                    )}
                    <div className="pg-spacer" />
                    <button
                        type="button"
                        className="pg-button"
                        disabled={
                            !dirty || stale || busy || !capabilities.manage
                        }
                        onClick={() => persist('draft')}
                    >
                        <Save size={16} />
                        {t('Save draft')}
                    </button>
                    <button
                        type="button"
                        className="ws-action"
                        disabled={
                            published || stale || busy || !capabilities.publish
                        }
                        onClick={() => persist('publish')}
                    >
                        <Globe2 size={16} />
                        {t('Publish')}
                    </button>
                </div>
            </div>
            {switchTarget !== null && (
                <Modal name={t('Switch pages?')} close={cancelSwitch}>
                    <div className="pg-form">
                        <p>
                            {t(
                                stored
                                    ? 'Leave without saving? Your edits are kept in this tab.'
                                    : 'Leave without saving? Your edits may be lost.',
                            )}
                        </p>
                        <div className="pg-end">
                            <Button
                                type="button"
                                data-initial-focus
                                onClick={cancelSwitch}
                            >
                                {t('Keep editing')}
                            </Button>
                            <Button
                                type="button"
                                variant="primary"
                                onClick={() => {
                                    setSwitchTarget(null);
                                    confirmation.current = {
                                        kind: 'switch',
                                        page: switchTarget,
                                    };
                                    switchPage(switchTarget);
                                }}
                            >
                                {t('Switch page')}
                            </Button>
                        </div>
                    </div>
                </Modal>
            )}
            {dialog === 'page-settings' && !template && (
                <Modal name={t('Page settings')} close={() => setDialog('')}>
                    <div className="pg-edit-language">
                        <CmsLocalePicker
                            value={lang}
                            locales={locales}
                            onChange={setLang}
                            showSummary
                        />
                    </div>
                    <div className="pg-form pg-titles">
                        <label>
                            {t('Page title')}
                            <input
                                lang={lang}
                                value={draft.title[lang]}
                                maxLength={125}
                                placeholder={draft.title.en}
                                onChange={(e) =>
                                    change({
                                        ...draft,
                                        title: {
                                            ...draft.title,
                                            [lang]: e.target.value,
                                        },
                                    })
                                }
                            />
                        </label>
                        <span className="pg-path">{liveUrl(lang)}</span>
                        {active.template === 'custom' &&
                            (lang === 'en' || active.locales.fr) && (
                                <>
                                    <div className="suite-row">
                                        <label htmlFor="pg-search-description">
                                            {t('Search description')}
                                        </label>
                                        <HelpTip
                                            label={t('Search description')}
                                            ariaLabel={t(
                                                'Help with search description',
                                            )}
                                        >
                                            {t(
                                                'A short summary for search results. Leave blank to omit it for this language.',
                                            )}
                                        </HelpTip>
                                    </div>
                                    <textarea
                                        id="pg-search-description"
                                        lang={lang}
                                        rows={2}
                                        maxLength={320}
                                        value={draft.description?.[lang] ?? ''}
                                        onChange={(e) =>
                                            change({
                                                ...draft,
                                                description: {
                                                    en:
                                                        draft.description?.en ??
                                                        '',
                                                    fr:
                                                        draft.description?.fr ??
                                                        '',
                                                    [lang]: e.target.value,
                                                },
                                            })
                                        }
                                    />
                                </>
                            )}
                    </div>

                    <div className="pg-end">
                        <Button type="button" onClick={() => setDialog('')}>
                            {t('Done')}
                        </Button>
                    </div>
                </Modal>
            )}
            {dialog === 'preview' && (
                <Preview
                    pageId={active.id}
                    title={liveTitle}
                    lang={lang}
                    locales={locales}
                    draft={nativePreview ? draft : undefined}
                    previewUrl={
                        nativePreview
                            ? liveUrl(lang)
                            : `${base}/page-builder/pages/${active.id}/preview?lang=${lang}`
                    }
                    close={() => setDialog('')}
                />
            )}
            {dialog === 'create' && (
                <NewPage
                    all={all}
                    createUrl={`${base}/page-builder/pages`}
                    close={() => {
                        confirmation.current = null;
                        setDialog('');
                    }}
                />
            )}
            {dialog &&
                dialog !== 'preview' &&
                dialog !== 'create' &&
                dialog !== 'page-settings' && (
                    <Modal
                        name={
                            dialog === 'discard'
                                ? t('Discard edits?')
                                : dialog === 'remove'
                                  ? t('Remove section?')
                                  : dialog === 'reset'
                                    ? t('Reset layout?')
                                    : t('Unpublish page?')
                        }
                        close={() => setDialog('')}
                    >
                        <div className="pg-form">
                            <p>
                                {dialog === 'discard'
                                    ? t('Your unsaved changes will be lost.')
                                    : dialog === 'remove'
                                      ? t(
                                            'This section will be removed from your draft. The live page will stay as it is until you publish.',
                                        )
                                      : dialog === 'reset'
                                        ? t(
                                              'Return this draft to the original sections and ordering. Shared website content stays as it is.',
                                          )
                                        : t(
                                              'Remove “:title” from the website and keep a draft. Remove any links to this page from your menus.',
                                              { title: liveTitle },
                                          )}
                            </p>
                            <div className="pg-end">
                                <button
                                    type="button"
                                    className="pg-button"
                                    onClick={() => setDialog('')}
                                >
                                    {t('Cancel')}
                                </button>
                                <button
                                    type="button"
                                    className="ws-action"
                                    disabled={busy || stale}
                                    onClick={() => {
                                        if (dialog === 'unpublish') {
                                            persist('unpublish');
                                            return;
                                        }
                                        if (dialog === 'discard') reset();
                                        if (dialog === 'reset') {
                                            change(saved);
                                            setSelected(
                                                saved.blocks[0]?.id ?? '',
                                            );
                                        }
                                        if (dialog === 'remove' && chosen) {
                                            const blocks = draft.blocks.filter(
                                                (b) => b.id !== chosen.id,
                                            );
                                            change({ ...draft, blocks });
                                            setSelected(blocks[0]?.id ?? '');
                                            setTab('copy');
                                        }
                                        setDialog('');
                                    }}
                                >
                                    {t(
                                        dialog === 'discard'
                                            ? 'Discard edits'
                                            : dialog === 'remove'
                                              ? 'Remove section'
                                              : dialog === 'reset'
                                                ? 'Reset layout'
                                                : 'Unpublish',
                                    )}
                                </button>
                            </div>
                        </div>
                    </Modal>
                )}
        </section>
    );
}
