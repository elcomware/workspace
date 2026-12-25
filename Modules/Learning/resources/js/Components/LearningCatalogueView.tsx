import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    UsersRound,
    Layers3,
    CalendarDays,
    ClipboardCheck,
    GraduationCap,
    Search,
    LayoutGrid,
    List,
    ChevronLeft,
    ChevronRight,
    Pencil,
    ArrowRight,
} from 'lucide-react';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { TabList } from '@/components/design-system/TabList';
import { Combobox } from '@/components/design-system/Controls';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { NewNode } from './NewNode';
import { kindLabels, kindIcons } from './labels';
import type { Catalogue, CatalogueRow } from './types';
import '@Modules/Learning/resources/css/learning-overview.css';
import '@Modules/Learning/resources/css/learning-catalogue.css';

export function LearningCatalogueView({
    base,
    locale,
    search,
    catalogue,
}: {
    base: string;
    locale: string;
    search: string;
    catalogue: Catalogue;
}) {
    const { t } = useT(),
        f = useFormat();
    const [term, setTerm] = useState(search),
        [view, setView] = useState<'grid' | 'list'>('grid');
    const path = base + '/curriculum';
    const go = (
        changes: Partial<Catalogue['filters']> = {},
        page = 1,
        perPage = catalogue.perPage,
        display = locale,
    ) =>
        router.get(
            path,
            {
                ...catalogue.filters,
                ...changes,
                search: term,
                locale: display,
                page,
                perPage,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const open = (r: CatalogueRow) =>
        path +
        '?' +
        new URLSearchParams({
            root: String(r.rootId),
            node: String(r.id),
            locale,
            search: term,
        }).toString();
    const opts = (values: Record<string, string>) =>
        Object.entries(values).map(([value, label]) => ({ value, label }));
    const localeLabel = (code: string) =>
        code === 'en'
            ? t('English')
            : code === 'fr'
              ? t('French')
              : code.toUpperCase();
    const metadata = (r: CatalogueRow) =>
        r.modes.length
            ? r.modes
                  .map((m) => t(m === 'cohort' ? 'Cohort' : 'Self-paced'))
                  .join(' · ')
            : t('No offerings');
    const title = (r: CatalogueRow) => r.title ?? t(kindLabels[r.kind]);
    const metrics = [
        {
            label: t('Active learners'),
            value: catalogue.metrics.activeLearners,
            icon: UsersRound,
            tone: 'success',
            href: base + '/records',
        },
        {
            label: t('Published courses'),
            value: catalogue.metrics.publishedCourses,
            icon: Layers3,
            tone: 'info',
            href: path + '?kind=course&status=published',
        },
        {
            label: t('Live cohorts'),
            value: catalogue.metrics.cohorts,
            icon: GraduationCap,
            tone: 'warning',
            href: base + '/offerings',
        },
        {
            label: t('Awaiting review'),
            value: catalogue.metrics.awaiting,
            icon: ClipboardCheck,
            tone: 'violet',
            href: base + '/marking',
        },
    ];
    const first = catalogue.total
        ? (catalogue.page - 1) * catalogue.perPage + 1
        : 0;
    const last = Math.min(catalogue.page * catalogue.perPage, catalogue.total);
    return (
        <div className="learning-catalogue-view">
            <div className="learning-toolbar learning-catalogue-actions">
                <div
                    className="learning-desk-switch"
                    role="group"
                    aria-label={t('View')}
                >
                    <Button
                        size="sm"
                        aria-pressed={view === 'grid'}
                        onClick={() => setView('grid')}
                    >
                        <LayoutGrid size={16} />
                        {t('Grid')}
                    </Button>
                    <Button
                        size="sm"
                        aria-pressed={view === 'list'}
                        onClick={() => setView('list')}
                    >
                        <List size={16} />
                        {t('List')}
                    </Button>
                </div>
                <span className="learning-spacer" />
                <Link
                    className="v-button v-secondary v-size-sm"
                    href={base + '/reports'}
                >
                    {t('Learning reports')}
                    <ArrowRight size={15} />
                </Link>
                <Combobox
                    label={t('Content language')}
                    value={locale}
                    options={catalogue.languages.map((code) => ({
                        value: code,
                        label: localeLabel(code),
                    }))}
                    onChange={(code) => go({}, 1, catalogue.perPage, code)}
                />
                <NewNode base={base} locale={locale} />
            </div>
            <div className="learning-catalogue-top">
                <div className="learning-desk-metrics">
                    {metrics.map(({ label, value, icon: Icon, tone, href }) => (
                        <Link key={label} href={href}>
                            <span className={'v-icon-tile tone-' + tone}>
                                <Icon size={21} />
                            </span>
                            <span>
                                <small>{label}</small>
                                <strong>{f.number(value)}</strong>
                            </span>
                        </Link>
                    ))}
                </div>
                <Panel className="learning-catalogue-next">
                    {catalogue.next ? (
                        <Link
                            href={
                                base +
                                '/sessions?offering=' +
                                catalogue.next.offeringId +
                                '&session=' +
                                catalogue.next.id
                            }
                        >
                            <CalendarDays size={21} />
                            <span>
                                <small>{t('Next session')}</small>
                                <strong>{catalogue.next.title}</strong>
                                <small>
                                    {catalogue.next.course} ·{' '}
                                    {f.dateTime(catalogue.next.startsAt)}
                                </small>
                            </span>
                            {catalogue.next.coverUrl ? (
                                <LearningArtwork
                                    className="learning-catalogue-next-art"
                                    url={catalogue.next.coverUrl}
                                />
                            ) : (
                                <ArrowRight size={16} />
                            )}
                        </Link>
                    ) : (
                        <div>
                            <CalendarDays size={21} />
                            <span>{t('No upcoming sessions')}</span>
                        </div>
                    )}
                </Panel>
            </div>
            <TabList
                id="learning-catalogue"
                label={t('Programmes & courses')}
                attached
                value={catalogue.filters.kind}
                onChange={(kind) => go({ kind })}
                items={[
                    {
                        id: 'all',
                        label: t('All programmes and courses'),
                        panelId: 'learning-catalogue-panel',
                    },
                    {
                        id: 'course',
                        label: t('Courses'),
                        panelId: 'learning-catalogue-panel',
                    },
                    {
                        id: 'programme',
                        label: t('Programmes'),
                        panelId: 'learning-catalogue-panel',
                    },
                ]}
            />
            <Panel
                id="learning-catalogue-panel"
                role="tabpanel"
                aria-labelledby={
                    'learning-catalogue-tab-' + catalogue.filters.kind
                }
                className="learning-catalogue-panel"
            >
                <div className="learning-catalogue-filters">
                    <form
                        className="learning-catalogue-search"
                        onSubmit={(e) => {
                            e.preventDefault();
                            go();
                        }}
                    >
                        <Search size={15} />
                        <input
                            aria-label={t('Search programmes and courses')}
                            placeholder={t('Search programmes and courses')}
                            value={term}
                            onChange={(e) => setTerm(e.target.value)}
                        />
                        <Button size="sm" type="submit">
                            {t('Search')}
                        </Button>
                    </form>
                    <Combobox
                        label={t('Delivery')}
                        value={catalogue.filters.delivery}
                        options={opts({
                            all: t('All'),
                            cohort: t('Cohort'),
                            self_paced: t('Self-paced'),
                        })}
                        onChange={(delivery) => go({ delivery })}
                    />
                    <Combobox
                        label={t('Language')}
                        value={catalogue.filters.language}
                        options={[
                            { value: 'all', label: t('All languages') },
                            ...catalogue.languages.map((code) => ({
                                value: code,
                                label: localeLabel(code),
                            })),
                        ]}
                        onChange={(language) => go({ language })}
                    />
                    <Combobox
                        label={t('Status')}
                        value={catalogue.filters.status}
                        options={opts({
                            all: t('All statuses'),
                            published: t('Published'),
                            draft: t('Draft'),
                        })}
                        onChange={(status) => go({ status })}
                    />
                </div>
                {view === 'grid' ? (
                    <div className="learning-catalogue-cards">
                        {catalogue.rows.map((row) => {
                            const Icon = kindIcons[row.kind] ?? GraduationCap;
                            return (
                                <article
                                    className="learning-catalogue-card"
                                    key={row.id}
                                >
                                    <Link
                                        href={open(row)}
                                        className="learning-catalogue-cover-link"
                                        aria-label={title(row)}
                                    >
                                        <LearningArtwork
                                            className="learning-catalogue-cover"
                                            url={row.coverUrl}
                                            icon={Icon}
                                        />
                                    </Link>
                                    <Link
                                        href={open(row)}
                                        className="learning-catalogue-card-title"
                                    >
                                        <span
                                            className={
                                                'v-icon-tile is-sm tone-' +
                                                (row.kind === 'course'
                                                    ? 'info'
                                                    : 'warning')
                                            }
                                        >
                                            <Icon size={17} />
                                        </span>
                                        <span>
                                            <strong>{title(row)}</strong>
                                            <small>
                                                {t(kindLabels[row.kind])} ·{' '}
                                                {metadata(row)}
                                            </small>
                                        </span>
                                        <span
                                            className="learning-catalogue-tags"
                                            title={row.locales
                                                .map((c) => c.toUpperCase())
                                                .join(', ')}
                                        >
                                            {row.locales
                                                .slice(0, 2)
                                                .map((code) => (
                                                    <span key={code}>
                                                        {code.toUpperCase()}
                                                    </span>
                                                ))}
                                            {row.locales.length > 2 && (
                                                <span>
                                                    +{row.locales.length - 2}
                                                </span>
                                            )}
                                        </span>
                                    </Link>
                                    <div className="learning-catalogue-progress">
                                        <span>
                                            <ClipboardCheck size={14} />
                                            {f.number(row.reviewed)}/
                                            {f.number(row.lessons)}{' '}
                                            {t('Lessons reviewed')}
                                        </span>
                                        <span>
                                            <UsersRound size={14} />
                                            {f.number(row.enrolments)}
                                        </span>
                                    </div>
                                    <footer>
                                        <span
                                            className="learning-catalogue-status"
                                            data-published={row.published}
                                        >
                                            {t(
                                                row.published
                                                    ? 'Published'
                                                    : 'Draft',
                                            )}
                                        </span>
                                        <Link href={open(row)}>
                                            <Pencil size={14} />
                                            {t('Edit')}
                                        </Link>
                                    </footer>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div className="learning-catalogue-list">
                        <table>
                            <thead>
                                <tr>
                                    <th>{t('Title')}</th>
                                    <th>{t('Type')}</th>
                                    <th>{t('Delivery')}</th>
                                    <th>{t('Language')}</th>
                                    <th>{t('Lessons reviewed')}</th>
                                    <th>{t('Enrolments')}</th>
                                    <th>{t('Status')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {catalogue.rows.map((row) => (
                                    <tr key={row.id}>
                                        <td>
                                            <Link href={open(row)}>
                                                <LearningArtwork
                                                    className="learning-catalogue-list-art"
                                                    url={row.coverUrl}
                                                />
                                                <strong>{title(row)}</strong>
                                            </Link>
                                        </td>
                                        <td>{t(kindLabels[row.kind])}</td>
                                        <td>{metadata(row)}</td>
                                        <td>
                                            {row.locales
                                                .map((c) => c.toUpperCase())
                                                .join(' · ') || '—'}
                                        </td>
                                        <td>
                                            {f.number(row.reviewed)}/
                                            {f.number(row.lessons)}
                                        </td>
                                        <td>{f.number(row.enrolments)}</td>
                                        <td>
                                            <span
                                                className="learning-catalogue-status"
                                                data-published={row.published}
                                            >
                                                {t(
                                                    row.published
                                                        ? 'Published'
                                                        : 'Draft',
                                                )}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {!catalogue.rows.length && (
                    <p className="learning-hint">
                        {t('No programmes or courses')}
                    </p>
                )}
                <footer className="learning-catalogue-pagination">
                    <span>
                        {f.number(first)}–{f.number(last)} /{' '}
                        {f.number(catalogue.total)}
                    </span>
                    <span className="learning-spacer" />
                    <Button
                        size="sm"
                        disabled={catalogue.page <= 1}
                        onClick={() => go({}, catalogue.page - 1)}
                        aria-label={t('Previous page')}
                    >
                        <ChevronLeft size={15} />
                    </Button>
                    <small>
                        {f.number(catalogue.page)} /{' '}
                        {f.number(catalogue.lastPage)}
                    </small>
                    <Button
                        size="sm"
                        disabled={catalogue.page >= catalogue.lastPage}
                        onClick={() => go({}, catalogue.page + 1)}
                        aria-label={t('Next page')}
                    >
                        <ChevronRight size={15} />
                    </Button>
                    <Combobox
                        label={t('Rows per page')}
                        value={String(catalogue.perPage)}
                        options={[6, 12, 24].map((n) => ({
                            value: String(n),
                            label: f.number(n),
                        }))}
                        onChange={(n) => go({}, 1, Number(n))}
                    />
                </footer>
            </Panel>
        </div>
    );
}
