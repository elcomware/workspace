import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    Eye,
    Globe2,
    LayoutGrid,
    PencilLine,
    Plus,
    Rows3,
    Search,
    Tags,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { pageItems } from '@/components/design-system/DataTable';
import { status } from '@/components/design-system/CMS';
import {
    serviceNames,
    type Content,
    type Entry,
    type Lang,
} from '@/components/design-system/cmsModel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { siteImage } from '@/lib/media-slots';
import { Glyph } from '@/pages/site/components/Glyph';

export function OfferGlyph({
    content,
    size = 20,
}: {
    content: Content;
    size?: number;
}) {
    return (
        <span className={'offer-glyph ' + content.service}>
            <Glyph name={content.icon} size={size} />
        </span>
    );
}

export function OfferCover({ content }: { content: Content }) {
    const src = siteImage(content.image, 640);
    const [failed, setFailed] = useState('');
    return (
        <span className={'offer-cover ' + content.service}>
            {src && failed !== src ? (
                <img
                    src={src}
                    alt=""
                    loading="lazy"
                    onError={() => setFailed(src)}
                />
            ) : (
                <Glyph name={content.icon} size={28} />
            )}
        </span>
    );
}

const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLocaleLowerCase();
export type OfferRecord = {
    id: number;
    group_id: number;
    group_name: string;
    code: string;
};
export type OfferGroup = { id: number; code: string; name: string };

type Props = {
    entries: Entry[];
    offers: OfferRecord[];
    groups: OfferGroup[];
    base: string;
    query: string;
    canManage: boolean;
    liveOfferUrls?: Record<string, Partial<Record<Lang, string>>>;
    publicPricingUrls?: Partial<Record<Lang, string>>;
};

export function OfferCatalogue({
    entries,
    offers,
    groups,
    base,
    query,
    canManage,
    liveOfferUrls,
    publicPricingUrls,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const primary: Lang = locale === 'fr' ? 'fr' : 'en';
    const secondary: Lang = primary === 'en' ? 'fr' : 'en';
    const params = new URLSearchParams(query);
    const [search, setSearch] = useState(params.get('q') ?? '');
    const [visibility, setVisibility] = useState(params.get('status') ?? 'all');
    const [grid, setGrid] = useState(params.get('view') === 'grid');
    const [pageSize, setPageSize] = useState(
        [9, 18, 36].includes(Number(params.get('perPage')))
            ? Number(params.get('perPage'))
            : 9,
    );
    const [requestedPage, setRequestedPage] = useState(
        Math.max(1, Number(params.get('page')) || 1),
    );
    const all = entries.filter((entry) => entry.kind === 'offer');
    const live = (entry: Entry) =>
        liveOfferUrls
            ? Boolean(
                  liveOfferUrls[entry.id]?.[primary] ||
                  liveOfferUrls[entry.id]?.[secondary],
              )
            : Boolean(entry.published);
    const title = (entry: Entry) =>
        entry.draft[primary].title.trim() ||
        entry.draft[secondary].title.trim() ||
        t('Untitled');
    const groupName = (entry: Entry) => {
        const record = offers.find((offer) => String(offer.id) === entry.id);
        const group =
            record && groups.find((item) => item.id === record.group_id);
        return group && group.code in serviceNames
            ? t(serviceNames[group.code as keyof typeof serviceNames])
            : record?.group_name || t(serviceNames[entry.draft.service]);
    };
    const filtered = all.filter((entry) => {
        const text = [
            entry.draft.en.title,
            entry.draft.fr.title,
            entry.draft.en.summary,
            entry.draft.fr.summary,
            groupName(entry),
        ].join(' ');
        return (
            normalize(text).includes(normalize(search)) &&
            (visibility === 'all' ||
                (visibility === 'live' && live(entry)) ||
                (visibility === 'draft' && status(entry) !== 'Published') ||
                (visibility === 'hidden' && !live(entry)))
        );
    });
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const page = Math.max(1, Math.min(requestedPage, pages));
    const start = (page - 1) * pageSize;
    const visible = filtered.slice(start, start + pageSize);
    const persistBrowse = (next: {
        search?: string;
        status?: string;
        grid?: boolean;
        page?: number;
        size?: number;
    }) => {
        const p = new URLSearchParams();
        const q = next.search ?? search,
            v = next.status ?? visibility,
            g = next.grid ?? grid,
            n = next.page ?? page,
            size = next.size ?? pageSize;
        if (q) p.set('q', q);
        if (v !== 'all') p.set('status', v);
        if (g) p.set('view', 'grid');
        if (n !== 1) p.set('page', String(n));
        if (size !== 9) p.set('perPage', String(size));
        router.replace({
            url: base + (p.size ? '?' + p.toString() : ''),
            preserveState: true,
            preserveScroll: true,
        });
    };
    const changePage = (n: number) => {
        setRequestedPage(n);
        persistBrowse({ page: n });
    };
    const href = (id: string) => {
        const p = new URLSearchParams({ open: id });
        if (search) p.set('q', search);
        if (visibility !== 'all') p.set('status', visibility);
        if (grid) p.set('view', 'grid');
        if (page !== 1) p.set('page', String(page));
        if (pageSize !== 9) p.set('perPage', String(pageSize));
        return base + '?' + p.toString();
    };
    const clear = () => {
        setSearch('');
        setVisibility('all');
        setRequestedPage(1);
        persistBrowse({ search: '', status: 'all', page: 1 });
    };
    const label = (entry: Entry) =>
        t(canManage ? 'Edit offer' : 'View') + ' ' + title(entry);
    const name = (entry: Entry) => (
        <span className="offer-name">
            <strong>{title(entry)}</strong>
            <small lang={secondary}>{entry.draft[secondary].title}</small>
        </span>
    );
    const price = (entry: Entry) => (
        <strong className="offer-price">
            {f.money(entry.draft.price, 'XOF')}
        </strong>
    );
    const badge = (entry: Entry) => (
        <span
            className={
                'offer-status ' +
                (status(entry) === 'Published' && live(entry)
                    ? 'is-live'
                    : entry.published
                      ? 'is-changed'
                      : 'is-draft')
            }
        >
            {t(
                status(entry) === 'Published' && !live(entry)
                    ? 'Not on site'
                    : status(entry),
            )}
        </span>
    );
    return (
        <div className="offer-workspace">
            <div className="offer-topbar">
                <div className="offer-indicators">
                    <span className="offer-status is-live">
                        <Globe2 size={13} />
                        {f.number(all.filter(live).length)} {t('Live on site')}
                    </span>
                    <span className="offer-status is-draft">
                        {f.number(
                            all.filter((entry) => status(entry) !== 'Published')
                                .length,
                        )}{' '}
                        {t('With drafts')}
                    </span>
                    <span className="offer-status is-draft">FCFA</span>
                </div>
                <div className="offer-actions">
                    {publicPricingUrls?.[primary] && (
                        <a
                            className="v-button v-secondary v-size-md"
                            href={publicPricingUrls[primary]}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink size={15} />
                            {t('View offers')}
                        </a>
                    )}
                    {canManage && (
                        <Link
                            className="v-button v-primary v-size-md"
                            href={href('new-offer')}
                        >
                            <Plus size={16} />
                            {t('New offer')}
                        </Link>
                    )}
                </div>
            </div>
            <Panel
                className="offer-panel"
                title={
                    <span className="offer-panel-title">
                        <span className="offer-glyph">
                            <Tags size={18} />
                        </span>
                        {t('Offers')} <small>({f.number(all.length)})</small>
                    </span>
                }
            >
                <div className="offer-toolbar">
                    <label className="offer-search">
                        <Search size={16} />
                        <input
                            aria-label={t('Search both languages')}
                            placeholder={t('Search both languages')}
                            value={search}
                            onChange={(e) => {
                                setSearch(e.target.value);
                                setRequestedPage(1);
                            }}
                        />
                    </label>
                    <span className="offer-result" aria-live="polite">
                        {t(':shown of :total items', {
                            shown: f.number(filtered.length),
                            total: f.number(all.length),
                        })}
                    </span>
                    <div className="offer-views">
                        <Combobox
                            label={t('Status')}
                            value={visibility}
                            onChange={(v) => {
                                setVisibility(v);
                                setRequestedPage(1);
                                persistBrowse({ status: v, page: 1 });
                            }}
                            options={[
                                { value: 'all', label: t('All statuses') },
                                { value: 'live', label: t('Live on site') },
                                { value: 'draft', label: t('With drafts') },
                                { value: 'hidden', label: t('Not on site') },
                            ]}
                        />
                        <div
                            className="offer-view-switch"
                            role="group"
                            aria-label={t('View')}
                        >
                            <Button
                                variant={grid ? 'ghost' : 'secondary'}
                                size="sm"
                                aria-label={t('List view')}
                                aria-pressed={!grid}
                                onClick={() => {
                                    setGrid(false);
                                    persistBrowse({ grid: false });
                                }}
                            >
                                <Rows3 size={17} />
                            </Button>
                            <Button
                                variant={grid ? 'secondary' : 'ghost'}
                                size="sm"
                                aria-label={t('Gallery view')}
                                aria-pressed={grid}
                                onClick={() => {
                                    setGrid(true);
                                    persistBrowse({ grid: true });
                                }}
                            >
                                <LayoutGrid size={17} />
                            </Button>
                        </div>
                    </div>
                </div>
                {!visible.length ? (
                    <div className="offer-empty">
                        <Search size={24} />
                        <strong>{t('No matching content')}</strong>
                        <Button onClick={clear}>{t('Clear filters')}</Button>
                    </div>
                ) : grid ? (
                    <div className="offer-gallery">
                        {visible.map((entry) => (
                            <Link
                                key={entry.id}
                                href={href(entry.id)}
                                aria-label={label(entry)}
                                className="offer-card"
                            >
                                <OfferCover content={entry.draft} />
                                <span className="offer-card-title">
                                    <OfferGlyph content={entry.draft} />
                                    {name(entry)}
                                </span>
                                <span className="offer-card-bottom">
                                    {price(entry)}
                                    {badge(entry)}
                                    {canManage ? (
                                        <PencilLine size={15} />
                                    ) : (
                                        <Eye size={15} />
                                    )}
                                </span>
                            </Link>
                        ))}
                    </div>
                ) : (
                    <table className="offer-table">
                        <thead>
                            <tr>
                                <th>{t('Offer')}</th>
                                <th>{t('Related service')}</th>
                                <th className="offer-number">
                                    {t('Starting price')}
                                </th>
                                <th>{t('Status')}</th>
                                <th>{t('Last edited')}</th>
                                <th>
                                    <span className="sr-only">
                                        {t('Actions')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {visible.map((entry) => (
                                <tr key={entry.id}>
                                    <td>
                                        <Link
                                            className="offer-record"
                                            aria-label={label(entry)}
                                            href={href(entry.id)}
                                        >
                                            <OfferCover content={entry.draft} />
                                            {name(entry)}
                                        </Link>
                                    </td>
                                    <td>
                                        <span
                                            className={
                                                'offer-group ' +
                                                entry.draft.service
                                            }
                                        >
                                            <OfferGlyph
                                                content={entry.draft}
                                                size={15}
                                            />
                                            {groupName(entry)}
                                        </span>
                                    </td>
                                    <td className="offer-number">
                                        {price(entry)}
                                    </td>
                                    <td>{badge(entry)}</td>
                                    <td>
                                        <time dateTime={entry.updated}>
                                            {f.date(entry.updated)}
                                        </time>
                                    </td>
                                    <td>
                                        <Link
                                            href={href(entry.id)}
                                            className="v-button v-icon v-size-sm"
                                            aria-label={label(entry)}
                                        >
                                            {canManage ? (
                                                <PencilLine size={16} />
                                            ) : (
                                                <Eye size={16} />
                                            )}
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
                <div className="offer-pagination">
                    <span aria-live="polite">
                        {t(':from–:to of :total', {
                            from: f.number(filtered.length ? start + 1 : 0),
                            to: f.number(start + visible.length),
                            total: f.number(filtered.length),
                        })}
                    </span>
                    <div className="offer-actions">
                        <span>{t('Rows per page')}</span>
                        <Combobox
                            label={t('Rows per page')}
                            value={pageSize}
                            onChange={(v) => {
                                setPageSize(Number(v));
                                setRequestedPage(1);
                                persistBrowse({ size: Number(v), page: 1 });
                            }}
                            options={[9, 18, 36].map((n) => ({
                                value: n,
                                label: f.number(n),
                            }))}
                        />
                        <Button
                            variant="icon"
                            size="sm"
                            aria-label={t('Previous page')}
                            disabled={page === 1}
                            onClick={() => changePage(page - 1)}
                        >
                            <ChevronLeft size={16} />
                        </Button>
                        {pageItems(page, pages).map((n, i) =>
                            n === 'gap' ? (
                                <span key={'gap-' + i}>…</span>
                            ) : (
                                <Button
                                    key={n}
                                    variant={n === page ? 'secondary' : 'ghost'}
                                    size="sm"
                                    disabled={n === page}
                                    aria-current={
                                        n === page ? 'page' : undefined
                                    }
                                    onClick={() => changePage(n)}
                                >
                                    {f.number(n)}
                                </Button>
                            ),
                        )}
                        <Button
                            variant="icon"
                            size="sm"
                            aria-label={t('Next page')}
                            disabled={page === pages}
                            onClick={() => changePage(page + 1)}
                        >
                            <ChevronRight size={16} />
                        </Button>
                    </div>
                </div>
            </Panel>
        </div>
    );
}
