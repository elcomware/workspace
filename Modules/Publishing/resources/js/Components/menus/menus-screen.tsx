import { useT } from '@/lib/i18n';
import { CmsLocalePicker } from '@/components/design-system/CmsLocalePicker';
import { MediaField } from '@/components/design-system/MediaPicker';
import { router, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Check,
    ChevronDown,
    ChevronsDownUp,
    ExternalLink,
    Eye,
    EyeOff,
    Globe2,
    IndentDecrease,
    IndentIncrease,
    LayoutPanelTop,
    PanelBottom,
    PencilLine,
    Plus,
    Save,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import {
    Tree,
    TreeRow,
    TreeToolbar,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Glyph as Mark } from '@/pages/site/components/Glyph';
import { icons } from '@/pages/site/lib/icons';
import type { Props } from '../../types';
import {
    ContactFields,
    contactIssue,
    emptyContact,
    type PublicContact,
} from './contact-fields';
import { brandMark } from '@/lib/media-slots';

const zones = ['header', 'footer', 'utility', 'rail'] as const;
type Zone = (typeof zones)[number];
const flatZone = (zone: Zone) => zone === 'utility' || zone === 'rail';
type MenuLang = { id: number; tag: string; label: string };
function localeLabel(locale: MenuLang): string {
    if (locale.label !== locale.tag) return locale.label;
    try {
        const name = new Intl.DisplayNames([locale.tag], {
            type: 'language',
        }).of(locale.tag);
        return name
            ? name[0].toLocaleUpperCase(locale.tag) + name.slice(1)
            : locale.tag;
    } catch {
        return locale.tag;
    }
}
type MenuNode = {
    id: string;
    label: Record<string, string>;
    desc: Record<string, string>;
    iconMedia?:
        | import('@/components/design-system/MediaPicker').MediaRef
        | null;
    icon: string;
    href: string;
    hidden: boolean;
    columns?: MenuNode[];
    links?: MenuNode[];
};
type MenuDocument = {
    contact: PublicContact;
    header: MenuNode[];
    footer: MenuNode[];
    utility?: MenuNode[];
    rail?: MenuNode[];
    tagline: Record<string, string>;
    cta: MenuNode;
};
const itemsOf = (doc: MenuDocument, zone: Zone) => doc[zone] ?? [];
type PageChoice = { href: string; en: string; fr: string; path: string };
type MenuBuilderProp = {
    siteId: number | null;
    languages: MenuLang[];
    draft: MenuDocument | null;
    published: MenuDocument | null;
    pages: PageChoice[];
    publicBase: string;
    canPublish: boolean;
};

type Row = {
    item: MenuNode;
    group?: MenuNode;
    column?: MenuNode;
    peers: MenuNode[];
};
type Scratch = { base: string; draft: MenuDocument };

const uid = () =>
    'm-' +
    (
        crypto.randomUUID?.() ??
        Date.now().toString(36) + Math.random().toString(36).slice(2)
    ).slice(0, 12);

const concise = (zone: Zone, group: MenuNode) =>
    zone === 'footer' || group.id === 'workspace';
const untouched = (a: MenuDocument, b: MenuDocument) =>
    JSON.stringify(a) === JSON.stringify(b);

function titleOf(item: MenuNode, tag: string, tags: string[]): string {
    if (item.label[tag]?.trim()) return item.label[tag];
    for (const t of tags) {
        if (item.label[t]?.trim()) return item.label[t];
    }
    return 'Untitled';
}

function outline(menu: MenuDocument, zone: Zone): Row[] {
    const rows: Row[] = [];
    for (const group of itemsOf(menu, zone)) {
        rows.push({ item: group, group, peers: itemsOf(menu, zone) });
        if (flatZone(zone)) continue;
        for (const column of group.columns ?? []) {
            if (!concise(zone, group))
                rows.push({
                    item: column,
                    group,
                    column,
                    peers: group.columns ?? [],
                });
            for (const item of column.links ?? [])
                rows.push({ item, group, column, peers: column.links ?? [] });
        }
    }
    if (zone === 'footer') rows.unshift({ item: menu.cta, peers: [] });
    return rows;
}

/** 0 = menu, 1 = column (or a footer link), 2 = link inside a column. */
function levelOf(row: Row, zone: Zone): 0 | 1 | 2 {
    if (row.item === row.group) return 0;
    if (row.item === row.column) return 1;
    return row.group && concise(zone, row.group) ? 1 : 2;
}

/** Public site language segment of a locale tag: en-GB -> en, fr-FR -> fr. */
export const publicLang = (tag: string) =>
    tag.toLowerCase().split(/[-_]/)[0] || 'en';

function resolveHref(
    href: string,
    _publicBase: string,
    tag: string,
    pages: PageChoice[],
): string {
    if (href.startsWith('page:')) {
        const page = pages.find((p) => p.href === href);
        return page
            ? `/${publicLang(tag)}/${page.path.replace(/^\//, '')}`
            : '#';
    }
    if (/^https:\/\//i.test(href)) {
        try {
            const url = new URL(href);
            return url.protocol === 'https:' && !url.username && !url.password
                ? url.href
                : '#';
        } catch {
            return '#';
        }
    }
    if (
        href === '/dashboard' ||
        href.startsWith('/dashboard?') ||
        href.startsWith('/work/') ||
        href === '/login'
    ) {
        return href;
    }
    if (href.startsWith('/') && !href.startsWith('//')) {
        return `/${publicLang(tag)}${href}`;
    }
    return '#';
}

function recover(key: string): Scratch | null {
    try {
        const saved = JSON.parse(
            sessionStorage.getItem(key) ?? 'null',
        ) as Scratch | null;
        return saved?.draft?.cta && saved.draft.header && saved.draft.footer
            ? saved
            : null;
    } catch {
        return null;
    }
}

function MenuPreview({
    draft,
    tag,
    tags,
    zone,
    select,
}: {
    draft: MenuDocument;
    tag: string;
    tags: string[];
    zone: Zone;
    select: (id: string) => void;
}) {
    const { t } = useT();
    const [tab, setTab] = useState('');
    const groups = itemsOf(draft, zone).filter((g) => !g.hidden);
    const active = groups.find((g) => g.id === tab) ?? groups[0];
    const footer = zone === 'footer';
    const labelOf = (n: MenuNode) => titleOf(n, tag, tags);

    function link(item: MenuNode) {
        return (
            <button
                type="button"
                className="mn-preview-link"
                key={item.id}
                onClick={() => select(item.id)}
            >
                {item.iconMedia ? (
                    <img
                        alt=""
                        width={20}
                        height={20}
                        src={item.iconMedia.url}
                    />
                ) : (
                    <Mark name={item.icon} />
                )}
                <span>
                    <b>{labelOf(item)}</b>
                    {!footer && item.desc?.[tag] && (
                        <small>{item.desc[tag]}</small>
                    )}
                </span>
            </button>
        );
    }

    if (flatZone(zone)) {
        return (
            <div
                className="cms-panel mn-preview"
                aria-label={t('Menu preview')}
                role="region"
            >
                <div className="mn-caption">
                    <Eye size={17} /> {t('Draft preview')} · {tag}
                </div>
                {draft[zone] === undefined ? (
                    <p>
                        {t(
                            'Links follow the published header and footer until you customise this location.',
                        )}
                    </p>
                ) : groups.length ? (
                    <div className="mn-shortcut-preview">
                        {groups.map(link)}
                    </div>
                ) : (
                    <p>{t('No links will appear when published.')}</p>
                )}
            </div>
        );
    }

    return (
        <div
            className="cms-panel mn-preview"
            aria-label={t('Menu preview')}
            role="region"
        >
            <div className="mn-caption">
                <Eye size={17} /> {t('Draft preview')} · {tag}
                <HelpTip label={t('Menu preview')}>
                    {t('Choose a link to edit it.')}
                </HelpTip>
            </div>
            <div className="mn-sample" lang={tag}>
                {footer ? (
                    <>
                        {!draft.cta.hidden && (
                            <button
                                className="mn-cta"
                                type="button"
                                onClick={() => select(draft.cta.id)}
                            >
                                <span>{draft.cta.desc?.[tag]}</span>
                                <b>
                                    {labelOf(draft.cta)}{' '}
                                    {draft.cta.iconMedia ? (
                                        <img
                                            alt=""
                                            width={20}
                                            height={20}
                                            src={draft.cta.iconMedia.url}
                                        />
                                    ) : (
                                        <Mark name={draft.cta.icon} />
                                    )}
                                </b>
                            </button>
                        )}
                        <address
                            style={{
                                whiteSpace: 'pre-line',
                                fontStyle: 'normal',
                            }}
                        >
                            {Object.values(draft.contact ?? emptyContact)
                                .filter(Boolean)
                                .join('\n')}
                        </address>
                        <p>{draft.tagline[tag] ?? ''}</p>
                    </>
                ) : (
                    <div className="mn-ribbon">
                        <img src={brandMark()} alt="Elcomware" width={48} />
                        {groups.map((g) => (
                            <button
                                type="button"
                                key={g.id}
                                aria-pressed={active === g}
                                onClick={() =>
                                    (g.columns?.length ?? 0) > 0
                                        ? setTab(g.id)
                                        : select(g.id)
                                }
                            >
                                {labelOf(g)}
                                {(g.columns?.length ?? 0) > 0 && (
                                    <ChevronDown size={14} />
                                )}
                            </button>
                        ))}
                    </div>
                )}
                <div className="mn-deck">
                    {footer
                        ? groups.map((g) => (
                              <section key={g.id}>
                                  <button
                                      className="mn-column"
                                      type="button"
                                      onClick={() => select(g.id)}
                                  >
                                      {g.iconMedia ? (
                                          <img
                                              alt=""
                                              width={20}
                                              height={20}
                                              src={g.iconMedia.url}
                                          />
                                      ) : (
                                          <Mark name={g.icon} size={18} />
                                      )}
                                      {labelOf(g)}
                                  </button>
                                  {(g.columns ?? [])
                                      .filter((c) => !c.hidden)
                                      .flatMap((c) =>
                                          (c.links ?? [])
                                              .filter((l) => !l.hidden)
                                              .map(link),
                                      )}
                              </section>
                          ))
                        : (active?.columns ?? [])
                              .filter((c) => !c.hidden)
                              .map((c) => (
                                  <section key={c.id}>
                                      <button
                                          className="mn-column"
                                          type="button"
                                          onClick={() =>
                                              select(
                                                  active.id === 'workspace'
                                                      ? active.id
                                                      : c.id,
                                              )
                                          }
                                      >
                                          {c.iconMedia ? (
                                              <img
                                                  alt=""
                                                  width={20}
                                                  height={20}
                                                  src={c.iconMedia.url}
                                              />
                                          ) : (
                                              <Mark name={c.icon} size={21} />
                                          )}
                                          {labelOf(c)}
                                      </button>
                                      {(c.links ?? [])
                                          .filter((l) => !l.hidden)
                                          .map(link)}
                                  </section>
                              ))}
                </div>
                {!groups.length && <p>{t('No menus are visible.')}</p>}
            </div>
        </div>
    );
}

/** Port of prototype office/Menus.tsx wired to MenuBuilderController. */
export function MenusScreen({ organization }: Props) {
    const { t } = useT();
    const page = usePage<{
        menuBuilder: MenuBuilderProp;
        auth: { user: { id: number } };
    }>();
    const { menuBuilder } = page.props;
    if (!menuBuilder.siteId || !menuBuilder.draft || !menuBuilder.published) {
        return (
            <section
                className="cms-area mn-builder"
                aria-label={t('Menu builder')}
            >
                <div className="cms-panel mn-inspect">
                    <p>{t('Create a website before configuring menus.')}</p>
                </div>
            </section>
        );
    }

    return (
        <Builder
            key={page.props.auth.user.id + '-' + menuBuilder.siteId}
            base={`/work/${organization.slug}/publishing`}
            member={String(page.props.auth.user.id)}
            data={menuBuilder}
            siteId={menuBuilder.siteId}
            saved={menuBuilder.draft}
            published={menuBuilder.published}
        />
    );
}

function Builder({
    base,
    member,
    data,
    siteId,
    saved,
    published,
}: {
    base: string;
    member: string;
    data: MenuBuilderProp;
    siteId: number;
    saved: MenuDocument;
    published: MenuDocument;
}) {
    const { t } = useT();
    const key = 'ew-menu-v1:' + member;
    const editorLangs = data.languages;
    const allTags = useMemo(
        () => data.languages.map((l) => l.tag),
        [data.languages],
    );

    const [scratch, setScratch] = useState(() => recover(key));
    const [zone, setZone] = useState<Zone>('header');
    const [langTag, setLangTag] = useState(editorLangs[0]?.tag ?? 'en-GB');
    const [selected, setSelected] = useState('');
    const [preview, setPreview] = useState(false);
    const [saving, setSaving] = useState(false);
    const [problem, setProblem] = useState('');
    const [noBackup, setNoBackup] = useState(false);
    const [confirm, setConfirm] = useState<
        'delete' | 'discard' | 'restore' | ''
    >('');
    const [customTarget, setCustomTarget] = useState('');
    const inspector = useRef<HTMLDivElement>(null);

    const draft = scratch?.draft ?? saved;
    const dirty = !untouched(saved, draft);
    const stale = dirty && scratch?.base !== JSON.stringify(saved);
    const live = untouched(published, draft);
    const rows = outline(draft, zone);
    const treeKey = `ew-menu-tree-v1:${member}:${siteId}:${zone}`;
    const expandable = rows
        .filter(
            (r) =>
                (r.item === r.group && (r.group?.columns?.length ?? 0) > 0) ||
                (r.item === r.column && (r.column?.links?.length ?? 0) > 0),
        )
        .map((r) => r.item.id);
    const tree = useTreeState(treeKey, expandable);
    const row = rows.find((r) => r.item.id === selected) ?? rows[0];
    const item = row?.item;
    const currentGroup = row?.group;
    const position = item ? row.peers.indexOf(item) : -1;
    const isHeader = zone === 'header';
    const isFlat = flatZone(zone);
    const isCta = item === draft.cta;
    const isGroup = !!item && 'columns' in item;
    const isColumn = !!item && 'links' in item;
    const isLink = !!item && !isGroup && !isColumn;
    const isFr = langTag.toLowerCase().startsWith('fr');
    const control = isCta
        ? t('Footer message')
        : isGroup
          ? isHeader
              ? t('Main menu')
              : t('Footer group')
          : isColumn
            ? t('Submenu column')
            : t('Menu link');
    const headerEnd = isHeader && row?.peers.at(-1)?.id === 'workspace' ? 1 : 0;
    const choices = useMemo(() => {
        const standard = [
            { href: '/services/', en: 'Services', fr: 'Services' },
            { href: '/work/', en: 'Our work', fr: 'Nos projets' },
            { href: '/about/', en: 'About us', fr: 'À propos' },
            { href: '/resources/', en: 'Resources', fr: 'Ressources' },
            { href: '/insights/', en: 'Journal', fr: 'Journal' },
            {
                href: '/pricing/',
                en: 'Compare options',
                fr: 'Comparer les offres',
            },
            { href: '/products/', en: 'Our products', fr: 'Nos produits' },
            { href: '/contact/', en: 'Contact', fr: 'Contact' },
            {
                href: '/services/identity/',
                en: 'Brand & identity',
                fr: 'Marque et identité',
            },
            {
                href: '/services/technology/',
                en: 'Websites, software & spaces',
                fr: 'Sites, logiciels et espaces',
            },
            {
                href: '/services/environment/',
                en: 'Installation & training',
                fr: 'Installation et formation',
            },
        ];
        const map = new Map<
            string,
            { href: string; label: string; en: string; fr: string }
        >();
        for (const p of [...standard, ...data.pages]) {
            map.set(p.href, {
                href: p.href,
                label: isFr ? p.fr : p.en,
                en: p.en,
                fr: p.fr,
            });
        }
        return [...map.values()];
    }, [data.pages, isFr]);
    const currentTarget = choices.find((p) => p.href === item?.href);

    function store(value: Scratch | null) {
        setScratch(value);
        setConfirm('');
        setProblem('');
        try {
            if (value) sessionStorage.setItem(key, JSON.stringify(value));
            else sessionStorage.removeItem(key);
            setNoBackup(false);
        } catch {
            setNoBackup(true);
        }
    }

    function choose(id: string, focus = false) {
        const target = rows.find((r) => r.item.id === id);
        if (target?.group && target.group !== target.item)
            tree.reveal(
                [target.group.id, target.column?.id].filter(
                    (x): x is string => !!x,
                ),
            );
        setSelected(id);
        setPreview(false);
        setConfirm('');
        setProblem('');
        setCustomTarget('');
        requestAnimationFrame(() => {
            if (!inspector.current) return;
            const rect = inspector.current.getBoundingClientRect();
            if (rect.top > window.innerHeight - 160 || rect.top < 60)
                inspector.current.scrollIntoView({ block: 'start' });
            if (focus)
                inspector.current
                    .querySelector<HTMLInputElement>('input[name="menu-label"]')
                    ?.select();
        });
    }

    function edit(
        change: (copy: MenuDocument, entry: Row) => void,
        id: string | undefined = item?.id,
    ) {
        const copy = structuredClone(draft);
        const entry = outline(copy, zone).find((r) => r.item.id === id);
        change(copy, entry ?? { item: copy.cta, peers: [] });
        store(
            untouched(copy, saved)
                ? null
                : { base: scratch?.base ?? JSON.stringify(saved), draft: copy },
        );
    }

    const patch = (fields: Partial<MenuNode>) =>
        edit((_, entry) => Object.assign(entry.item, fields));

    const blankMap = (en: string, fr: string) => {
        const map: Record<string, string> = {};
        for (const t of allTags) {
            const lang = publicLang(t);
            map[t] = lang === 'fr' ? fr : lang === 'en' ? en : '';
        }
        return map;
    };

    function add(kind: 'menu' | 'column' | 'link', parent?: string) {
        if (kind === 'menu' && itemsOf(draft, zone).length >= 16) {
            setProblem(t('Each location can hold up to 16 menus.'));
            return;
        }
        if (kind === 'column' && (currentGroup?.columns?.length ?? 0) >= 12) {
            setProblem(t('A menu can hold up to 12 columns.'));
            return;
        }
        if (
            kind === 'link' &&
            ((row.column ?? currentGroup?.columns?.[0])?.links?.length ?? 0) >=
                50
        ) {
            setProblem(t('A column can hold up to 50 links.'));
            return;
        }
        const id = uid();
        const baseNode = {
            id,
            icon: 'link',
            href: '/',
            hidden: false,
            desc: blankMap('', ''),
        };
        edit((copy) => {
            if (kind === 'menu') {
                if (isFlat) {
                    (copy[zone] ??= []).push({
                        ...baseNode,
                        label: blankMap('New link', 'Nouveau lien'),
                    });
                    return;
                }
                const workspace = itemsOf(copy, zone).findIndex(
                    (g) => g.id === 'workspace',
                );
                const group: MenuNode = {
                    ...baseNode,
                    icon: 'folder',
                    label: blankMap('New menu', 'Nouveau menu'),
                    columns: [],
                };
                itemsOf(copy, zone).splice(
                    workspace === -1 ? itemsOf(copy, zone).length : workspace,
                    0,
                    group,
                );
                return;
            }
            const group = itemsOf(copy, zone).find(
                (g) => g.id === currentGroup?.id,
            );
            if (!group) return;
            group.columns ??= [];
            if (kind === 'column') {
                group.columns.push({
                    ...baseNode,
                    label: blankMap('New column', 'Nouvelle colonne'),
                    icon: 'layers',
                    links: [],
                });
                return;
            }
            if (!group.columns.length) {
                group.columns.push({
                    id: uid(),
                    label: { ...group.label },
                    desc: { ...group.desc },
                    icon: group.icon,
                    href: group.href,
                    hidden: false,
                    links: [],
                });
            }
            const column =
                group.columns.find((c) => c.id === parent) ?? group.columns[0];
            column.links ??= [];
            column.links.push({
                ...baseNode,
                label: blankMap('New link', 'Nouveau lien'),
            });
        });
        choose(id, true);
    }

    function move(direction: number, id = item?.id) {
        const target = rows.find((r) => r.item.id === id);
        if (
            !target ||
            target.item === draft.cta ||
            target.item.id === 'workspace'
        )
            return;
        const at = target.peers.indexOf(target.item);
        const to = at + direction;
        const last = target.peers.length - 1 - (isHeaderPeers(target) ? 1 : 0);
        if (to < 0 || to > last) return;
        choose(target.item.id);
        edit((_, entry) => {
            entry.peers.splice(at, 1);
            entry.peers.splice(to, 0, entry.item);
        }, target.item.id);
    }

    /** The header keeps its "Workspace" menu pinned at the end. */
    function isHeaderPeers(target: Row) {
        return (
            isHeader &&
            target.item === target.group &&
            target.peers.at(-1)?.id === 'workspace'
        );
    }

    const limitFor = (level: number, group?: MenuNode, column?: MenuNode) =>
        level === 0
            ? itemsOf(draft, zone).length >= 16
                ? t('Each location can hold up to 16 menus.')
                : ''
            : level === 1 && group && !concise(zone, group)
              ? (group.columns?.length ?? 0) >= 12
                  ? t('A menu can hold up to 12 columns.')
                  : ''
              : (column?.links?.length ?? 0) >= 50
                ? t('A column can hold up to 50 links.')
                : '';

    /**
     * Drag and drop. Dropping beside a row puts the item next to it (same
     * level); dropping on a menu or column puts it inside, at the end.
     */
    function relocate(
        sourceId: string,
        targetId: string,
        where: 'before' | 'after' | 'into',
    ) {
        const source = rows.find((r) => r.item.id === sourceId);
        const target = rows.find((r) => r.item.id === targetId);
        if (!source || !target || source === target) return;
        if (source.item === draft.cta || source.item.id === 'workspace') return;
        const from = levelOf(source, zone);
        const to = levelOf(target, zone);
        const isInside = where === 'into';
        if (
            isInside
                ? to !== from - 1 && !(to === 0 && from === 2)
                : to !== from
        )
            return;
        if (
            isInside &&
            from === 2 &&
            to === 0 &&
            !(target.item.columns?.length ?? 0)
        )
            return;
        // A node cannot move into itself.
        if (target.group === source.item || target.column === source.item)
            return;
        edit((copy) => {
            const rowsNow = outline(copy, zone);
            const src = rowsNow.find((r) => r.item.id === sourceId);
            const dst = rowsNow.find((r) => r.item.id === targetId);
            if (!src || !dst) return;
            let container: MenuNode[];
            if (isInside) {
                if (to === 0) {
                    const group = dst.item;
                    const cols = (group.columns ??= []);
                    if (from === 1 && !concise(zone, group)) container = cols;
                    else {
                        // A link dropped on a menu joins its last column.
                        if (!cols.length)
                            cols.push({
                                id: uid(),
                                label: { ...group.label },
                                desc: { ...group.desc },
                                icon: group.icon,
                                href: group.href,
                                hidden: false,
                                links: [],
                            });
                        container = cols[cols.length - 1].links ??= [];
                    }
                } else container = dst.item.links ??= [];
                if (
                    container !== src.peers &&
                    limitFor(
                        from,
                        dst.group,
                        to === 1 ? dst.item : dst.group?.columns?.at(-1),
                    )
                ) {
                    setProblem(
                        limitFor(
                            from,
                            dst.group,
                            to === 1 ? dst.item : dst.group?.columns?.at(-1),
                        ),
                    );
                    return;
                }
                src.peers.splice(src.peers.indexOf(src.item), 1);
                container.push(src.item);
                return;
            }
            container = dst.peers;
            if (container !== src.peers) {
                const column = dst.column ?? dst.group?.columns?.[0];
                const message = limitFor(from, dst.group, column);
                if (message) {
                    setProblem(message);
                    return;
                }
            }
            src.peers.splice(src.peers.indexOf(src.item), 1);
            let index =
                container.indexOf(dst.item) + (where === 'after' ? 1 : 0);
            const pinned = container.findIndex((n) => n.id === 'workspace');
            if (isHeader && to === 0 && pinned !== -1)
                index = Math.min(index, pinned);
            container.splice(index, 0, src.item);
        }, sourceId);
        tree.reveal([targetId]);
    }

    function canShift(entry: Row | undefined, direction: 1 | -1) {
        if (
            isFlat ||
            !entry ||
            entry.item === draft.cta ||
            entry.item.id === 'workspace'
        )
            return false;
        const level = levelOf(entry, zone);
        if (direction === -1) return level > 0;
        const at = entry.peers.indexOf(entry.item);
        return at > 0 && (level === 0 || entry.item === entry.column);
    }

    /**
     * Indent / outdent. Indent folds a menu into the menu above it as a
     * column, or a column into the column above it as a link; outdent lifts
     * a link to a column of its own, or a column to a menu of its own.
     * Nothing is lost: children travel with the item.
     */
    function shift(id: string, direction: 1 | -1) {
        const target = rows.find((r) => r.item.id === id);
        if (
            !target ||
            target.item === draft.cta ||
            target.item.id === 'workspace'
        )
            return;
        const level = levelOf(target, zone);
        const plain = (n: MenuNode): MenuNode => ({
            id: n.id,
            label: { ...n.label },
            desc: { ...n.desc },
            icon: n.icon,
            href: n.href,
            hidden: n.hidden,
        });
        if (!canShift(target, direction)) return;
        const problemText =
            direction === -1
                ? limitFor(level - 1, target.group, undefined)
                : '';
        if (problemText) {
            setProblem(problemText);
            return;
        }
        edit((copy) => {
            const entry = outline(copy, zone).find((r) => r.item.id === id);
            if (!entry) return;
            const node = entry.item;
            const index = entry.peers.indexOf(node);
            if (direction === 1) {
                const previous = entry.peers[index - 1];
                entry.peers.splice(index, 1);
                if (level === 0) {
                    // Menu -> column of the menu above (links flattened in).
                    const links: MenuNode[] = [];
                    for (const column of node.columns ?? []) {
                        if (!concise(zone, node)) links.push(plain(column));
                        links.push(...(column.links ?? []));
                    }
                    const columns = (previous.columns ??= []);
                    if (concise(zone, previous)) {
                        if (!columns.length)
                            columns.push({
                                ...plain(previous),
                                id: uid(),
                                links: [],
                            });
                        (columns[0].links ??= []).push(plain(node), ...links);
                    } else columns.push({ ...plain(node), links });
                } else {
                    // Column -> link of the column above, its links follow it.
                    (previous.links ??= []).push(
                        plain(node),
                        ...(node.links ?? []),
                    );
                }
            } else if (
                level === 2 ||
                (level === 1 && concise(zone, entry.group ?? node))
            ) {
                // Link -> column of its own (menu of its own in the footer).
                const group = entry.group!;
                entry.peers.splice(index, 1);
                if (concise(zone, group)) {
                    const at2 = itemsOf(copy, zone).findIndex(
                        (g) => g.id === group.id,
                    );
                    itemsOf(copy, zone).splice(at2 + 1, 0, {
                        ...plain(node),
                        columns: [],
                    });
                } else {
                    const column = entry.column!;
                    const list = group.columns ?? [];
                    list.splice(list.indexOf(column) + 1, 0, {
                        ...plain(node),
                        links: [],
                    });
                }
            } else {
                // Column -> menu of its own.
                const group = entry.group!;
                entry.peers.splice(index, 1);
                const at2 = itemsOf(copy, zone).findIndex(
                    (g) => g.id === group.id,
                );
                const workspace = itemsOf(copy, zone).findIndex(
                    (g) => g.id === 'workspace',
                );
                const place = Math.min(
                    at2 + 1,
                    workspace === -1 ? Infinity : workspace,
                );
                itemsOf(copy, zone).splice(place, 0, {
                    ...plain(node),
                    columns: [
                        { ...plain(node), id: uid(), links: node.links ?? [] },
                    ],
                });
            }
        }, id);
        tree.reveal(
            [target.group?.id, target.column?.id].filter(
                (x): x is string => !!x,
            ),
        );
    }

    // Drag state for the tree.
    const [dragId, setDragId] = useState('');
    const [dropOn, setDropOn] = useState<{
        id: string;
        where: 'before' | 'after' | 'into';
    } | null>(null);
    function dropWhere(
        e: React.DragEvent,
        target: Row,
    ): 'before' | 'after' | 'into' | null {
        const source = rows.find((r) => r.item.id === dragId);
        if (!source || source.item === target.item) return null;
        const from = levelOf(source, zone);
        const to = levelOf(target, zone);
        if (source.item.id === 'workspace' || source.item === draft.cta)
            return null;
        const box = e.currentTarget.getBoundingClientRect();
        const y = (e.clientY - box.top) / Math.max(box.height, 1);
        const canInto =
            to === from - 1 ||
            (to === 0 && from === 2 && (target.item.columns?.length ?? 0) > 0);
        const sameLevel = to === from;
        if (target.item.id === 'workspace' && isHeader)
            return sameLevel && y < 0.5 ? 'before' : null;
        if (canInto && (!sameLevel || (y > 0.3 && y < 0.7))) return 'into';
        if (sameLevel) return y < 0.5 ? 'before' : 'after';
        return null;
    }

    function remove() {
        if (!item) return;
        edit((_, entry) => entry.peers.splice(position, 1));
        choose(
            isGroup
                ? ''
                : isColumn || !currentGroup || concise(zone, currentGroup)
                  ? (currentGroup?.id ?? '')
                  : (row.column?.id ?? ''),
        );
    }

    function save(publish: boolean) {
        if (saving || stale) return;
        setProblem('');
        setConfirm('');
        const cProblem = contactIssue({ ...emptyContact, ...draft.contact }, t);
        if (cProblem) {
            setProblem(cProblem);
            return;
        }
        for (const location of zones) {
            for (const { item: node } of outline(draft, location)) {
                const resolved = resolveHref(
                    node.href,
                    data.publicBase,
                    langTag,
                    data.pages,
                );
                const missingTag = publish
                    ? allTags.find((t) => !(node.label[t] ?? '').trim())
                    : undefined;
                if (resolved === '#' || missingTag) {
                    setZone(location);
                    if (
                        missingTag &&
                        editorLangs.some((l) => l.tag === missingTag)
                    )
                        setLangTag(missingTag);
                    choose(node.id);
                    setProblem(
                        resolved === '#'
                            ? t(
                                  'Choose a page or enter a valid site path or HTTPS address.',
                              )
                            : t('Add the :language label before publishing.', {
                                  language: missingTag ?? '',
                              }),
                    );
                    return;
                }
            }
        }

        setSaving(true);
        const endpoint = publish
            ? `${base}/menu-builder/publish`
            : `${base}/menu-builder/draft`;
        router.post(
            endpoint,
            { site_id: siteId, menus: draft },
            {
                preserveScroll: true,
                onSuccess: () => {
                    store(null);
                    setSaving(false);
                },
                onError: (errors) => {
                    setSaving(false);
                    setProblem(
                        Object.values(errors)[0] ??
                            t(
                                'Changes could not be saved. Your edits are still here.',
                            ),
                    );
                },
            },
        );
    }

    const previewHref = item
        ? resolveHref(item.href, data.publicBase, langTag, data.pages)
        : '#';

    return (
        <section className="cms-area mn-builder" aria-label={t('Menu builder')}>
            <fieldset disabled={saving} className="mn-wrap">
                <div className="cms-head">
                    <div className="cms-actions mn-targets">
                        <div
                            role="group"
                            aria-label={t('Menu location')}
                            className="cms-versions mn-locations"
                        >
                            {zones.map((value) => (
                                <button
                                    type="button"
                                    key={value}
                                    aria-pressed={zone === value}
                                    onClick={() => {
                                        setZone(value);
                                        setSelected('');
                                        setConfirm('');
                                        setProblem('');
                                    }}
                                >
                                    {value === 'header' ? (
                                        <LayoutPanelTop size={16} />
                                    ) : value === 'footer' ? (
                                        <PanelBottom size={16} />
                                    ) : (
                                        <Mark
                                            name={
                                                value === 'utility'
                                                    ? 'link'
                                                    : 'layers'
                                            }
                                            size={16}
                                        />
                                    )}
                                    {t(
                                        (
                                            {
                                                header: 'Header',
                                                footer: 'Footer',
                                                utility: 'Utility links',
                                                rail: 'Quick links',
                                            } as const
                                        )[value],
                                    )}
                                </button>
                            ))}
                        </div>
                        <CmsLocalePicker
                            value={langTag}
                            label={t('Editing language')}
                            locales={editorLangs.map((locale) => ({
                                code: locale.tag,
                                label: localeLabel(locale),
                            }))}
                            onChange={setLangTag}
                        />
                    </div>
                    <div className="cms-actions mn-review">
                        <button
                            type="button"
                            className="cms-button"
                            aria-pressed={preview}
                            onClick={() => {
                                setConfirm('');
                                setPreview(!preview);
                            }}
                        >
                            {preview ? (
                                <PencilLine size={16} />
                            ) : (
                                <Eye size={16} />
                            )}
                            {t(preview ? 'Edit menus' : 'Preview')}
                        </button>
                        {['en', 'fr'].includes(publicLang(langTag)) && (
                            <a
                                className="cms-button"
                                href={`/${publicLang(langTag)}/`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink size={16} />
                                {t('View site')}
                            </a>
                        )}
                    </div>
                    {!preview && (
                        <details className="mn-contact cms-panel">
                            <summary
                                aria-label={t('Contact details & social links')}
                                title={t('Contact details & social links')}
                            >
                                <Mark name="map" size={17} />{' '}
                                <span>
                                    {t('Contact details & social links')}
                                </span>
                                <span className="mn-short">{t('Contact')}</span>
                            </summary>
                            <p>
                                {t(
                                    'These details are shared with Settings, the website, proposals and invoices.',
                                )}
                            </p>
                            <ContactFields
                                value={{ ...emptyContact, ...draft.contact }}
                                onChange={(contact) =>
                                    edit((copy) => {
                                        copy.contact = contact;
                                    })
                                }
                            />
                        </details>
                    )}
                </div>
                {preview ? (
                    <MenuPreview
                        tag={langTag}
                        tags={allTags}
                        zone={zone}
                        draft={draft}
                        select={choose}
                    />
                ) : (
                    <div className="mn-columns">
                        <div className="cms-panel mn-structure">
                            <div className="mn-top">
                                <h2>
                                    {t(
                                        (
                                            {
                                                header: 'Main navigation',
                                                footer: 'Footer navigation',
                                                utility: 'Utility links',
                                                rail: 'Quick links',
                                            } as const
                                        )[zone],
                                    )}
                                </h2>
                                <button
                                    type="button"
                                    className="cms-link"
                                    onClick={() => add('menu')}
                                >
                                    <Plus size={16} />
                                    {t(isFlat ? 'Add link' : 'Add menu')}
                                </button>
                            </div>
                            {isFlat && draft[zone] === undefined && (
                                <div className="mn-shortcut-notice">
                                    <p>
                                        {t(
                                            'Links follow the published header and footer until you customise this location.',
                                        )}
                                    </p>
                                    <button
                                        type="button"
                                        className="cms-button"
                                        onClick={() =>
                                            edit((copy) => {
                                                copy[zone] = [];
                                            })
                                        }
                                    >
                                        {t('Use custom links')}
                                    </button>
                                </div>
                            )}
                            {isFlat && draft[zone]?.length === 0 && (
                                <p className="mn-shortcut-notice">
                                    {t('No links will appear when published.')}
                                </p>
                            )}
                            <div className="mn-treebar">
                                {!isFlat && (
                                    <TreeToolbar
                                        state={tree}
                                        label={t('Menu structure')}
                                    />
                                )}
                                <HelpTip label={t('Arranging menus')}>
                                    {isFlat
                                        ? t('Drag links to reorder them.')
                                        : t(
                                              'Drag a row beside another to reorder it, or onto a menu or column to move it inside. With the keyboard: arrows move around, Left and Right close and open, Alt+Up and Alt+Down reorder, Alt+Shift+Left and Alt+Shift+Right outdent and indent.',
                                          )}
                                </HelpTip>
                            </div>
                            <Tree
                                label={t('Menu structure')}
                                className="mn-tree"
                            >
                                {rows.map((entry) => {
                                    const node = entry.item;
                                    const cta = node === draft.cta;
                                    const level = cta
                                        ? 0
                                        : levelOf(entry, zone);
                                    const group = entry.group;
                                    const column = entry.column;
                                    if (
                                        level >= 1 &&
                                        group &&
                                        !tree.isOpen(group.id)
                                    )
                                        return null;
                                    if (
                                        level === 2 &&
                                        column &&
                                        !tree.isOpen(column.id)
                                    )
                                        return null;
                                    const parentId =
                                        level === 0
                                            ? undefined
                                            : level === 2
                                              ? column?.id
                                              : group?.id;
                                    const kids =
                                        level === 0
                                            ? (group?.columns?.length ?? 0)
                                            : level === 1 && column === node
                                              ? (node.links?.length ?? 0)
                                              : 0;
                                    const hidden = !!(
                                        node.hidden ||
                                        column?.hidden ||
                                        group?.hidden
                                    );
                                    const name = cta
                                        ? t('Footer message')
                                        : titleOf(node, langTag, allTags);
                                    const movable =
                                        !cta && node.id !== 'workspace';
                                    const here =
                                        dropOn?.id === node.id
                                            ? dropOn.where
                                            : null;
                                    return (
                                        <TreeRow
                                            key={node.id}
                                            id={node.id}
                                            parentId={parentId}
                                            depth={level}
                                            name={name}
                                            label={name}
                                            icon={
                                                node.iconMedia ? (
                                                    <img
                                                        alt=""
                                                        width={20}
                                                        height={20}
                                                        src={node.iconMedia.url}
                                                    />
                                                ) : (
                                                    <Mark
                                                        name={node.icon}
                                                        size={
                                                            level === 0
                                                                ? 18
                                                                : 16
                                                        }
                                                    />
                                                )
                                            }
                                            trailing={
                                                <>
                                                    {hidden && (
                                                        <EyeOff size={14} />
                                                    )}
                                                    {kids > 0 && (
                                                        <small className="mn-count">
                                                            {kids}
                                                        </small>
                                                    )}
                                                </>
                                            }
                                            muted={hidden}
                                            selected={node === item}
                                            tabbable={node === item}
                                            open={
                                                kids > 0
                                                    ? tree.isOpen(node.id)
                                                    : undefined
                                            }
                                            onToggle={(open) =>
                                                tree.setOpen(node.id, open)
                                            }
                                            onSelect={() => choose(node.id)}
                                            onMove={(d) => move(d, node.id)}
                                            onIndent={
                                                isFlat
                                                    ? undefined
                                                    : (d) => shift(node.id, d)
                                            }
                                            drag={{
                                                draggable: movable,
                                                over: here,
                                                onDragStart: (e) => {
                                                    setDragId(node.id);
                                                    e.dataTransfer.setData(
                                                        'text/plain',
                                                        node.id,
                                                    );
                                                    e.dataTransfer.effectAllowed =
                                                        'move';
                                                },
                                                onDragOver: (e) => {
                                                    const where = dropWhere(
                                                        e,
                                                        entry,
                                                    );
                                                    if (where) {
                                                        e.preventDefault();
                                                        if (
                                                            dropOn?.id !==
                                                                node.id ||
                                                            dropOn.where !==
                                                                where
                                                        )
                                                            setDropOn({
                                                                id: node.id,
                                                                where,
                                                            });
                                                    } else if (dropOn)
                                                        setDropOn(null);
                                                },
                                                onDragLeave: () =>
                                                    setDropOn((d) =>
                                                        d?.id === node.id
                                                            ? null
                                                            : d,
                                                    ),
                                                onDrop: (e) => {
                                                    e.preventDefault();
                                                    const where = dropWhere(
                                                        e,
                                                        entry,
                                                    );
                                                    const source = dragId;
                                                    setDropOn(null);
                                                    setDragId('');
                                                    if (where)
                                                        relocate(
                                                            source,
                                                            node.id,
                                                            where,
                                                        );
                                                },
                                                onDragEnd: () => {
                                                    setDragId('');
                                                    setDropOn(null);
                                                },
                                            }}
                                        />
                                    );
                                })}
                            </Tree>
                        </div>
                        <div
                            className="cms-panel cms-section mn-inspect"
                            ref={inspector}
                        >
                            {!item ? (
                                <p>
                                    {t(
                                        isFlat
                                            ? 'Add a link to get started.'
                                            : 'Add a menu to get started.',
                                    )}
                                </p>
                            ) : (
                                <>
                                    <div className="mn-top">
                                        <h2>{control}</h2>
                                        <div className="cms-actions">
                                            {!isCta &&
                                                item.id !== 'workspace' && (
                                                    <div
                                                        className="cms-view"
                                                        role="group"
                                                        aria-label={t(
                                                            'Position',
                                                        )}
                                                    >
                                                        <button
                                                            type="button"
                                                            title={t('Move up')}
                                                            aria-label={t(
                                                                'Move up',
                                                            )}
                                                            disabled={
                                                                position <= 0
                                                            }
                                                            onClick={() =>
                                                                move(-1)
                                                            }
                                                        >
                                                            <ArrowUp
                                                                size={16}
                                                            />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            title={t(
                                                                'Move down',
                                                            )}
                                                            aria-label={t(
                                                                'Move down',
                                                            )}
                                                            disabled={
                                                                position >=
                                                                row.peers
                                                                    .length -
                                                                    1 -
                                                                    headerEnd
                                                            }
                                                            onClick={() =>
                                                                move(1)
                                                            }
                                                        >
                                                            <ArrowDown
                                                                size={16}
                                                            />
                                                        </button>
                                                        {!isFlat && (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    title={t(
                                                                        'Outdent (Alt+Shift+Left)',
                                                                    )}
                                                                    aria-label={t(
                                                                        'Outdent',
                                                                    )}
                                                                    disabled={
                                                                        !canShift(
                                                                            row,
                                                                            -1,
                                                                        )
                                                                    }
                                                                    onClick={() =>
                                                                        shift(
                                                                            item.id,
                                                                            -1,
                                                                        )
                                                                    }
                                                                >
                                                                    <IndentDecrease
                                                                        size={
                                                                            16
                                                                        }
                                                                    />
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    title={t(
                                                                        'Indent (Alt+Shift+Right)',
                                                                    )}
                                                                    aria-label={t(
                                                                        'Indent',
                                                                    )}
                                                                    disabled={
                                                                        !canShift(
                                                                            row,
                                                                            1,
                                                                        )
                                                                    }
                                                                    onClick={() =>
                                                                        shift(
                                                                            item.id,
                                                                            1,
                                                                        )
                                                                    }
                                                                >
                                                                    <IndentIncrease
                                                                        size={
                                                                            16
                                                                        }
                                                                    />
                                                                </button>
                                                            </>
                                                        )}
                                                    </div>
                                                )}
                                            {!isFlat &&
                                                !isGroup &&
                                                !isCta &&
                                                currentGroup && (
                                                    <button
                                                        type="button"
                                                        className="mn-show"
                                                        title={t(
                                                            'Collapse this menu in the structure',
                                                        )}
                                                        onClick={() => {
                                                            tree.setOpen(
                                                                currentGroup.id,
                                                                false,
                                                            );
                                                            choose(
                                                                currentGroup.id,
                                                            );
                                                            requestAnimationFrame(
                                                                () =>
                                                                    document
                                                                        .querySelector<HTMLElement>(
                                                                            '.mn-tree [aria-selected="true"]',
                                                                        )
                                                                        ?.focus(),
                                                            );
                                                        }}
                                                    >
                                                        <ChevronsDownUp
                                                            size={16}
                                                        />
                                                        {t('Collapse menu')}
                                                    </button>
                                                )}
                                            <button
                                                type="button"
                                                className="mn-show"
                                                aria-pressed={!item.hidden}
                                                onClick={() =>
                                                    patch({
                                                        hidden: !item.hidden,
                                                    })
                                                }
                                            >
                                                {item.hidden ? (
                                                    <EyeOff size={16} />
                                                ) : (
                                                    <Eye size={16} />
                                                )}
                                                {t(
                                                    item.hidden
                                                        ? 'Hidden'
                                                        : 'Visible',
                                                )}
                                            </button>
                                        </div>
                                    </div>
                                    {!isFlat &&
                                    row.group?.hidden &&
                                    !isGroup ? (
                                        <small>
                                            {t('The parent menu is hidden.')}
                                        </small>
                                    ) : (
                                        row.column?.hidden &&
                                        isLink && (
                                            <small>
                                                {t(
                                                    'The parent column is hidden.',
                                                )}
                                            </small>
                                        )
                                    )}
                                    {isCta && (
                                        <label>
                                            {t('Studio statement')}
                                            <textarea
                                                rows={2}
                                                lang={langTag}
                                                value={
                                                    draft.tagline[langTag] ?? ''
                                                }
                                                maxLength={200}
                                                onChange={(e) =>
                                                    edit((copy) => {
                                                        copy.tagline[langTag] =
                                                            e.target.value;
                                                    })
                                                }
                                            />
                                        </label>
                                    )}
                                    <label>
                                        {isCta ? t('Button label') : t('Label')}
                                        <input
                                            name="menu-label"
                                            autoComplete="off"
                                            maxLength={60}
                                            lang={langTag}
                                            value={item.label[langTag] ?? ''}
                                            onChange={(e) =>
                                                patch({
                                                    label: {
                                                        ...item.label,
                                                        [langTag]:
                                                            e.target.value,
                                                    },
                                                })
                                            }
                                        />
                                    </label>
                                    {isLink && (isCta || isHeader) && (
                                        <label>
                                            {isCta
                                                ? t('Invitation')
                                                : t('Description')}
                                            <textarea
                                                rows={2}
                                                maxLength={160}
                                                lang={langTag}
                                                placeholder={
                                                    isFr
                                                        ? 'Courte présentation facultative'
                                                        : 'Optional short introduction'
                                                }
                                                value={
                                                    item.desc?.[langTag] ?? ''
                                                }
                                                onChange={(e) =>
                                                    patch({
                                                        desc: {
                                                            ...item.desc,
                                                            [langTag]:
                                                                e.target.value,
                                                        },
                                                    })
                                                }
                                            />
                                        </label>
                                    )}
                                    {item.id !== 'workspace' && (
                                        <>
                                            <label>
                                                {t('Destination')}
                                                <span className="cms-select">
                                                    <select
                                                        aria-label={t(
                                                            'Destination',
                                                        )}
                                                        value={
                                                            !currentTarget ||
                                                            customTarget ===
                                                                item.id
                                                                ? 'custom'
                                                                : item.href
                                                        }
                                                        onChange={(e) => {
                                                            const target =
                                                                e.target.value;
                                                            setCustomTarget(
                                                                target ===
                                                                    'custom'
                                                                    ? item.id
                                                                    : '',
                                                            );
                                                            if (
                                                                target !==
                                                                'custom'
                                                            ) {
                                                                patch({
                                                                    href: target,
                                                                });
                                                            }
                                                        }}
                                                    >
                                                        {choices.map((p) => (
                                                            <option
                                                                key={p.href}
                                                                value={p.href}
                                                            >
                                                                {p.label}
                                                            </option>
                                                        ))}
                                                        <option value="custom">
                                                            {t(
                                                                'Custom address',
                                                            )}
                                                        </option>
                                                    </select>
                                                    <ChevronDown size={16} />
                                                </span>
                                            </label>
                                            {(!currentTarget ||
                                                customTarget === item.id) && (
                                                <label>
                                                    {t('Link address')}
                                                    <input
                                                        lang="en"
                                                        placeholder="/services/ or https://…"
                                                        autoComplete="off"
                                                        maxLength={500}
                                                        value={item.href}
                                                        onChange={(e) =>
                                                            patch({
                                                                href: e.target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <small>
                                                        {t(
                                                            'Local links starting with / follow the visitor’s language.',
                                                        )}
                                                    </small>
                                                </label>
                                            )}
                                            {previewHref === '#' ? (
                                                <span className="mn-bad">
                                                    {t(
                                                        'Choose a site path or an HTTPS address.',
                                                    )}
                                                </span>
                                            ) : (
                                                <a
                                                    href={previewHref}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="mn-path"
                                                >
                                                    <ExternalLink size={14} />
                                                    {previewHref}
                                                </a>
                                            )}
                                        </>
                                    )}
                                    <MediaField
                                        label={t('Choose menu icon')}
                                        value={
                                            item.iconMedia
                                                ? [item.iconMedia]
                                                : []
                                        }
                                        onChange={([iconMedia]) =>
                                            patch({
                                                iconMedia: iconMedia ?? null,
                                            })
                                        }
                                    />
                                    <div className="mn-icon-choice">
                                        <span className="cms-cover-label">
                                            {t('Icon')}{' '}
                                            <small>{item.icon}</small>
                                        </span>
                                        <div
                                            className="mn-icons"
                                            role="group"
                                            aria-label={t('Choose an icon')}
                                        >
                                            {Object.keys(icons).map((name) => (
                                                <button
                                                    type="button"
                                                    key={name}
                                                    aria-label={t(
                                                        'Use the :icon icon',
                                                        { icon: name },
                                                    )}
                                                    title={name}
                                                    aria-pressed={
                                                        item.icon === name
                                                    }
                                                    onClick={() =>
                                                        patch({
                                                            icon: name,
                                                            iconMedia: null,
                                                        })
                                                    }
                                                >
                                                    <Mark
                                                        name={name}
                                                        size={18}
                                                    />
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                    {currentGroup && (
                                        <div className="mn-edit-commands">
                                            {!isFlat &&
                                                (isGroup &&
                                                !concise(zone, currentGroup) ? (
                                                    <button
                                                        type="button"
                                                        className="cms-button"
                                                        onClick={() =>
                                                            add('column')
                                                        }
                                                    >
                                                        <Plus size={16} />
                                                        {t('Add column')}
                                                    </button>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="cms-button"
                                                        onClick={() =>
                                                            add(
                                                                'link',
                                                                row.column?.id,
                                                            )
                                                        }
                                                    >
                                                        <Plus size={16} />
                                                        {t('Add link')}
                                                    </button>
                                                ))}
                                            {item.id !== 'workspace' && (
                                                <button
                                                    className="cms-link"
                                                    type="button"
                                                    onClick={() =>
                                                        setConfirm('delete')
                                                    }
                                                >
                                                    <Trash2 size={15} />
                                                    {isFlat
                                                        ? t('Delete link')
                                                        : t('Delete')}
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </>
                            )}
                        </div>
                    </div>
                )}
                <div className="cms-panel cms-savebar">
                    {stale && (
                        <div className="cms-alert" role="alert">
                            {t('The shared draft has changed.')}{' '}
                            <button type="button" onClick={() => store(null)}>
                                {t('Load saved draft')}
                            </button>{' '}
                            {t('or')}{' '}
                            <button
                                type="button"
                                onClick={() =>
                                    store({
                                        base: JSON.stringify(saved),
                                        draft,
                                    })
                                }
                            >
                                {t('keep my edits')}
                            </button>
                            .
                        </div>
                    )}
                    {problem && (
                        <div className="cms-alert" role="alert">
                            {problem}
                        </div>
                    )}
                    {noBackup && (
                        <div className="cms-alert" role="alert">
                            {t(
                                'This tab cannot store edits. Save your changes before leaving.',
                            )}
                        </div>
                    )}
                    {confirm && item ? (
                        <div className="cms-save-actions">
                            <span>
                                {confirm === 'delete'
                                    ? t(
                                          isGroup || isColumn
                                              ? 'Remove “:title” and its links?'
                                              : 'Remove “:title”?',
                                          {
                                              title: titleOf(
                                                  item,
                                                  langTag,
                                                  allTags,
                                              ),
                                          },
                                      )
                                    : confirm === 'restore'
                                      ? t(
                                            'Replace this draft with the live menus?',
                                        )
                                      : t('Discard unsaved edits?')}
                            </span>
                            <div className="cms-actions">
                                <button
                                    type="button"
                                    className="cms-button"
                                    onClick={() => setConfirm('')}
                                >
                                    {t('Cancel')}
                                </button>
                                <button
                                    type="button"
                                    className="cms-button cms-danger"
                                    onClick={() => {
                                        if (confirm === 'delete') remove();
                                        else if (confirm === 'restore')
                                            store({
                                                base: JSON.stringify(saved),
                                                draft: published,
                                            });
                                        else store(null);
                                    }}
                                >
                                    {confirm === 'delete'
                                        ? t('Confirm delete')
                                        : confirm === 'restore'
                                          ? t('Restore live version')
                                          : t('Discard changes')}
                                </button>
                            </div>
                        </div>
                    ) : (
                        <div className="cms-save-actions">
                            <div className="cms-actions">
                                <span
                                    className={
                                        'cms-pill' +
                                        (live && !dirty ? ' cms-live' : '')
                                    }
                                >
                                    {t(
                                        saving
                                            ? 'Saving…'
                                            : dirty
                                              ? 'Unsaved changes'
                                              : live
                                                ? 'Published'
                                                : 'Saved draft',
                                    )}
                                </span>
                                {(dirty || !live) && (
                                    <button
                                        type="button"
                                        className="cms-link"
                                        onClick={() =>
                                            setConfirm(
                                                dirty ? 'discard' : 'restore',
                                            )
                                        }
                                    >
                                        <Undo2 size={16} />
                                        {t(
                                            dirty
                                                ? 'Discard edits'
                                                : 'Restore live menus',
                                        )}
                                    </button>
                                )}
                            </div>
                            <div className="cms-actions">
                                <button
                                    type="button"
                                    className="cms-button"
                                    disabled={stale || !dirty}
                                    onClick={() => save(false)}
                                >
                                    <Save size={16} />
                                    {t('Save draft')}
                                </button>
                                <button
                                    type="button"
                                    className="cms-button cms-primary"
                                    disabled={
                                        stale ||
                                        (live && !dirty) ||
                                        !data.canPublish
                                    }
                                    onClick={() => save(true)}
                                >
                                    {live && !dirty ? (
                                        <Check size={16} />
                                    ) : (
                                        <Globe2 size={16} />
                                    )}
                                    {t('Publish')}
                                </button>
                            </div>
                        </div>
                    )}
                </div>
                <p className="cms-help">
                    <Globe2 size={16} />
                    <span>
                        <HelpTip label={t('Menu translations')}>
                            {t(
                                'All languages use the same menu structure. Edit the regional wording in Locales.',
                            )}
                        </HelpTip>{' '}
                        <button
                            type="button"
                            className="cms-link"
                            onClick={() =>
                                router.get(base, { view: 'locales' })
                            }
                        >
                            {t('Locales')}
                        </button>
                    </span>
                </p>
            </fieldset>
        </section>
    );
}
