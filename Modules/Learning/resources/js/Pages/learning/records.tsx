import { Head, Link, router } from '@inertiajs/react';
import {
    UsersRound,
    CircleCheck,
    CalendarClock,
    GraduationCap,
    FileText,
    Search,
    ChevronLeft,
    ChevronRight,
    UserRoundCheck,
    Layers3,
    Hourglass,
    ClipboardCheck,
    Award,
    History,
    ShieldCheck,
    Pause,
    Play,
    ArrowUpRight,
} from 'lucide-react';
import { useState } from 'react';
import { Metrics } from '@/components/design-system/OperationsKit';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { TabList } from '@/components/design-system/TabList';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import type { Transcript } from '@/components/design-system/LearningTranscriptContent';
import type { Credential } from '@/components/design-system/LearningCredentialCards';
import { useFormat } from '@/lib/format';
import { useT, msg } from '@/lib/i18n';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-records.css';

type Tab = 'enrolments' | 'results' | 'documents' | 'history';
type Person = {
    id: number;
    learner: string;
    state: string;
    enrolments: number;
};
type Enrolment = {
    id: number;
    course: string;
    locale: string;
    state: string;
    startsAt: string;
    endsAt: string | null;
    completed: number;
    lessons: number;
    completionRecorded: boolean;
    verified: boolean;
};
type Grant = Enrolment & { canSuspend: boolean; canResume: boolean };
type Event = {
    id: number;
    from: string;
    to: string;
    reason: string;
    at: string;
};
type Register = {
    stats: {
        total: number;
        learners: number;
        active: number;
        suspended: number;
        expired: number;
        completed: number;
        inProgress: number;
    };
    rows: Person[];
    selected:
        | (Omit<Person, 'enrolments'> & {
              enrolments: Enrolment[];
              enrolmentTotal: number;
              enrolmentPage: number;
              enrolmentLastPage: number;
              grant: Grant | null;
              history: Event[];
              historyLastPage: number;
              results: Transcript | null;
              documents: {
                  reference: string;
                  recordedAt: string;
                  credentials: Credential[];
              } | null;
          })
        | null;
    total: number;
    page: number;
    perPage: number;
    lastPage: number;
    search: string;
    state: string;
    tab: Tab;
    tabPage: number;
};
const statuses: Record<string, string> = {
    all: msg('All statuses'),
    active: msg('Active'),
    suspended: msg('Suspended'),
    revoked: msg('Revoked'),
    expired: msg('Expired'),
    not_started: msg('Not started'),
    mixed: msg('Mixed access'),
    pending: msg('Pending'),
    passed: msg('Passed'),
    not_passed: msg('Not passed'),
    recorded: msg('Recorded'),
    valid: msg('Valid certificate'),
    withdrawn: msg('Withdrawn'),
    superseded: msg('Superseded'),
    failed: msg('Certificate rendering failed'),
    unavailable: msg('Certificate file unavailable'),
    review_required: msg('Review required'),
};
function State({ state }: { state: string }) {
    const { t } = useT();
    return (
        <span className="learning-record-state" data-state={state}>
            <span aria-hidden="true" />
            {t(statuses[state] ?? 'Pending')}
        </span>
    );
}
function Initials({ name }: { name: string }) {
    return (
        <span className="learning-record-avatar" aria-hidden="true">
            {name
                .trim()
                .split(/\s+/)
                .slice(0, 2)
                .map((n) => n[0])
                .join('')
                .toUpperCase()}
        </span>
    );
}
function Progress({ row }: { row: Enrolment }) {
    const f = useFormat();
    const { t } = useT();
    return (
        <span className="learning-record-progress">
            <progress
                max={Math.max(1, row.lessons)}
                value={Math.min(row.completed, row.lessons)}
                aria-label={t('Lessons completed')}
            />
            <small>
                {f.number(row.completed)} / {f.number(row.lessons)}
            </small>
        </span>
    );
}
export default function LearningRecords({
    organization,
    register,
}: {
    organization: Organization;
    register: Register;
}) {
    const { t } = useT(),
        f = useFormat(),
        [search, setSearch] = useState(register.search),
        [decision, setDecision] = useState<'suspend' | 'resume' | null>(null),
        [reason, setReason] = useState(''),
        [error, setError] = useState(''),
        [busy, setBusy] = useState(false);
    const base = '/work/' + organization.slug + '/learning',
        path = base + '/records',
        person = register.selected,
        grant = person?.grant;
    function go(next: Record<string, string | number | null>) {
        router.get(
            path,
            {
                search: register.search,
                state: register.state,
                page: register.page,
                perPage: register.perPage,
                learner: person?.id ?? undefined,
                grant: grant?.id ?? undefined,
                tab: register.tab,
                detailPage: person?.enrolmentPage ?? 1,
                tabPage: register.tabPage,
                ...next,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    function selectGrant(id: number) {
        go({ grant: id, tabPage: 1 });
    }
    function requestChange(kind: 'suspend' | 'resume') {
        setReason('');
        setError('');
        setDecision(kind);
    }
    return (
        <main
            className="learning-workspace learning-records op"
            data-workspace="delivery"
        >
            <Head title={t('Learner records')} />
            <Panel
                title={
                    <span className="learning-record-heading">
                        <UsersRound size={23} />
                        {t('Learner register')}
                    </span>
                }
                description={
                    f.number(register.stats.learners) + ' ' + t('Learners')
                }
                actions={
                    <Combobox
                        label={t('Status')}
                        value={register.state}
                        options={Object.entries(statuses)
                            .filter(([k]) =>
                                [
                                    'all',
                                    'active',
                                    'suspended',
                                    'revoked',
                                    'expired',
                                    'not_started',
                                ].includes(k),
                            )
                            .map(([value, label]) => ({
                                value,
                                label: t(label),
                            }))}
                        onChange={(state) =>
                            go({
                                state,
                                page: 1,
                                learner: null,
                                grant: null,
                                detailPage: 1,
                                tabPage: 1,
                            })
                        }
                    />
                }
            >
                <Metrics
                    items={[
                        [
                            t('Active enrolments'),
                            f.number(register.stats.active),
                            UserRoundCheck,
                        ],
                        [
                            t('Suspended'),
                            f.number(register.stats.suspended),
                            Hourglass,
                        ],
                        [
                            t('Expired'),
                            f.number(register.stats.expired),
                            CalendarClock,
                        ],
                        [
                            t('Enrolments'),
                            f.number(register.stats.total),
                            Layers3,
                        ],
                        [
                            t('In progress'),
                            f.number(register.stats.inProgress),
                            GraduationCap,
                        ],
                        [
                            t('Completion recorded'),
                            f.number(register.stats.completed),
                            CircleCheck,
                        ],
                    ]}
                />
            </Panel>
            <div className="learning-record-grid">
                <Panel
                    title={t('Learners')}
                    actions={<small>{f.number(register.total)}</small>}
                    className="learning-record-list-panel"
                >
                    <form
                        className="learning-record-search"
                        onSubmit={(e) => {
                            e.preventDefault();
                            go({
                                search,
                                page: 1,
                                learner: null,
                                grant: null,
                                detailPage: 1,
                                tabPage: 1,
                            });
                        }}
                    >
                        <input
                            aria-label={t('Search learners')}
                            placeholder={t('Search learners')}
                            maxLength={100}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="icon"
                            size="sm"
                            aria-label={t('Search')}
                        >
                            <Search size={16} />
                        </Button>
                    </form>
                    <div className="learning-record-list-head">
                        <span>{t('Learner')}</span>
                        <span>{t('Status')}</span>
                        <span>{t('Enrolments')}</span>
                    </div>
                    <ul className="learning-record-list">
                        {register.rows.map((row) => (
                            <li key={row.id}>
                                <button
                                    type="button"
                                    data-active={person?.id === row.id}
                                    aria-pressed={person?.id === row.id}
                                    onClick={() =>
                                        go({
                                            learner: row.id,
                                            grant: null,
                                            detailPage: 1,
                                            tabPage: 1,
                                            tab: 'enrolments',
                                        })
                                    }
                                >
                                    <span className="learning-record-person">
                                        <Initials name={row.learner} />
                                        <strong>{row.learner}</strong>
                                    </span>
                                    <State state={row.state} />
                                    <span className="learning-record-number">
                                        {f.number(row.enrolments)}
                                    </span>
                                </button>
                            </li>
                        ))}
                        {!register.rows.length && (
                            <li className="learning-record-empty">
                                {t('No learner records')}
                            </li>
                        )}
                    </ul>
                    <div className="learning-record-pagination">
                        <Combobox
                            label={t('Rows per page')}
                            value={String(register.perPage)}
                            options={[10, 20, 50].map((n) => ({
                                value: String(n),
                                label: String(n),
                            }))}
                            onChange={(n) =>
                                go({
                                    perPage: Number(n),
                                    page: 1,
                                    learner: null,
                                    grant: null,
                                    detailPage: 1,
                                    tabPage: 1,
                                })
                            }
                        />
                        <div>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Previous')}
                                disabled={register.page <= 1}
                                onClick={() =>
                                    go({
                                        page: register.page - 1,
                                        learner: null,
                                        grant: null,
                                        detailPage: 1,
                                        tabPage: 1,
                                    })
                                }
                            >
                                <ChevronLeft size={16} />
                            </Button>
                            <small>
                                {f.number(register.page)} /{' '}
                                {f.number(register.lastPage)}
                            </small>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Next')}
                                disabled={register.page >= register.lastPage}
                                onClick={() =>
                                    go({
                                        page: register.page + 1,
                                        learner: null,
                                        grant: null,
                                        detailPage: 1,
                                        tabPage: 1,
                                    })
                                }
                            >
                                <ChevronRight size={16} />
                            </Button>
                        </div>
                    </div>
                </Panel>
                {person && grant ? (
                    <div className="learning-record-inspector">
                        <Panel
                            title={
                                <span className="learning-record-heading">
                                    <Initials name={person.learner} />
                                    {person.learner}
                                </span>
                            }
                            actions={
                                <span className="learning-record-identity">
                                    {grant.verified && (
                                        <span>
                                            <ShieldCheck size={16} />
                                            {t('Verified')}
                                        </span>
                                    )}
                                    <State state={person.state} />
                                </span>
                            }
                        >
                            <TabList<Tab>
                                id="learner-detail"
                                label={t('Learner records')}
                                attached
                                value={register.tab}
                                onChange={(tab) => go({ tab, tabPage: 1 })}
                                items={[
                                    {
                                        id: 'enrolments',
                                        label: t('Enrolments'),
                                        icon: GraduationCap,
                                        badge: person.enrolmentTotal,
                                        panelId: 'learner-detail-panel',
                                    },
                                    {
                                        id: 'results',
                                        label: t('Results'),
                                        icon: ClipboardCheck,
                                        panelId: 'learner-detail-panel',
                                    },
                                    {
                                        id: 'documents',
                                        label: t('Documents'),
                                        icon: Award,
                                        panelId: 'learner-detail-panel',
                                    },
                                    {
                                        id: 'history',
                                        label: t('History'),
                                        icon: History,
                                        panelId: 'learner-detail-panel',
                                    },
                                ]}
                            />
                            <section
                                role="tabpanel"
                                id="learner-detail-panel"
                                aria-labelledby={
                                    'learner-detail-tab-' + register.tab
                                }
                                className="learning-record-tab-panel"
                            >
                                <div className="learning-record-enrolments">
                                    <div className="learning-record-enrolment-head">
                                        <span>{t('Course')}</span>
                                        <span>{t('Status')}</span>
                                        <span>{t('Validity')}</span>
                                        <span>{t('Progress')}</span>
                                    </div>
                                    {person.enrolments.map((row) => (
                                        <button
                                            type="button"
                                            key={row.id}
                                            data-active={row.id === grant.id}
                                            aria-pressed={row.id === grant.id}
                                            onClick={() => selectGrant(row.id)}
                                        >
                                            <span className="learning-record-course">
                                                <GraduationCap size={18} />
                                                <span>
                                                    <strong>
                                                        {row.course}
                                                    </strong>
                                                    <small>
                                                        {row.locale.toUpperCase()}
                                                        {row.completionRecorded
                                                            ? ' · ' +
                                                              t(
                                                                  'Completion recorded',
                                                              )
                                                            : ''}
                                                    </small>
                                                </span>
                                            </span>
                                            <State state={row.state} />
                                            <small>
                                                {f.date(row.startsAt)} –{' '}
                                                {row.endsAt
                                                    ? f.date(row.endsAt)
                                                    : t('No fixed end')}
                                            </small>
                                            <Progress row={row} />
                                        </button>
                                    ))}
                                    {person.enrolmentLastPage > 1 && (
                                        <div className="learning-record-pagination">
                                            <Button
                                                variant="icon"
                                                size="sm"
                                                aria-label={t('Previous')}
                                                disabled={
                                                    person.enrolmentPage <= 1
                                                }
                                                onClick={() =>
                                                    go({
                                                        detailPage:
                                                            person.enrolmentPage -
                                                            1,
                                                        grant: null,
                                                        tabPage: 1,
                                                    })
                                                }
                                            >
                                                <ChevronLeft size={16} />
                                            </Button>
                                            <small>
                                                {person.enrolmentPage} /{' '}
                                                {person.enrolmentLastPage}
                                            </small>
                                            <Button
                                                variant="icon"
                                                size="sm"
                                                aria-label={t('Next')}
                                                disabled={
                                                    person.enrolmentPage >=
                                                    person.enrolmentLastPage
                                                }
                                                onClick={() =>
                                                    go({
                                                        detailPage:
                                                            person.enrolmentPage +
                                                            1,
                                                        grant: null,
                                                        tabPage: 1,
                                                    })
                                                }
                                            >
                                                <ChevronRight size={16} />
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                {register.tab === 'enrolments' && (
                                    <div className="learning-record-course-detail">
                                        <div>
                                            <h3>
                                                {grant.course} · {t('Access')}
                                            </h3>
                                            <dl>
                                                <dt>{t('Status')}</dt>
                                                <dd>
                                                    <State
                                                        state={grant.state}
                                                    />
                                                </dd>
                                                <dt>{t('Access starts')}</dt>
                                                <dd>
                                                    {f.date(grant.startsAt)}
                                                </dd>
                                                <dt>{t('Access ends')}</dt>
                                                <dd>
                                                    {grant.endsAt
                                                        ? f.date(grant.endsAt)
                                                        : t('No fixed end')}
                                                </dd>
                                                <dt>
                                                    {t('Lessons completed')}
                                                </dt>
                                                <dd>
                                                    <Progress row={grant} />
                                                </dd>
                                            </dl>
                                            <div className="learning-record-actions">
                                                {grant.canResume && (
                                                    <Button
                                                        size="sm"
                                                        variant="primary"
                                                        onClick={() =>
                                                            requestChange(
                                                                'resume',
                                                            )
                                                        }
                                                    >
                                                        <Play size={15} />
                                                        {t('Resume access')}
                                                    </Button>
                                                )}
                                                {grant.canSuspend && (
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() =>
                                                            requestChange(
                                                                'suspend',
                                                            )
                                                        }
                                                    >
                                                        <Pause size={15} />
                                                        {t('Suspend access')}
                                                    </Button>
                                                )}
                                                <Link
                                                    className="learning-link"
                                                    href={
                                                        base +
                                                        '/completions/' +
                                                        grant.id
                                                    }
                                                >
                                                    <ArrowUpRight size={15} />
                                                    {t('Completion record')}
                                                </Link>
                                            </div>
                                        </div>
                                        <div>
                                            <h3>{t('Access history')}</h3>
                                            {person.history.length ? (
                                                person.history.map((e) => (
                                                    <article
                                                        className="learning-record-event"
                                                        key={e.id}
                                                    >
                                                        <State state={e.to} />
                                                        <small>
                                                            {f.dateTime(e.at)}
                                                        </small>
                                                        <p>{e.reason}</p>
                                                    </article>
                                                ))
                                            ) : (
                                                <p className="learning-record-empty">
                                                    {t(
                                                        'No access changes recorded',
                                                    )}
                                                </p>
                                            )}
                                            {person.history.length > 0 && (
                                                <Button
                                                    variant="secondary"
                                                    size="sm"
                                                    onClick={() =>
                                                        go({
                                                            tab: 'history',
                                                            tabPage: 1,
                                                        })
                                                    }
                                                >
                                                    {t('History')}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                )}
                                {register.tab === 'results' && (
                                    <div className="learning-record-course-detail learning-record-full">
                                        <h3>
                                            {grant.course} · {t('Results')}
                                        </h3>
                                        {person.results?.rows.length ? (
                                            person.results.rows.map((row) => (
                                                <div
                                                    className="learning-record-data-row"
                                                    key={row.id}
                                                >
                                                    <strong>{row.title}</strong>
                                                    <State state={row.status} />
                                                    <span>
                                                        {row.score === null
                                                            ? '—'
                                                            : f.number(
                                                                  row.score /
                                                                      100,
                                                              ) + '%'}
                                                    </span>
                                                </div>
                                            ))
                                        ) : (
                                            <p className="learning-record-empty">
                                                {t('No assessment results')}
                                            </p>
                                        )}
                                        {person.results &&
                                            person.results.lastPage > 1 && (
                                                <div className="learning-record-pagination">
                                                    <Button
                                                        variant="icon"
                                                        size="sm"
                                                        aria-label={t(
                                                            'Previous',
                                                        )}
                                                        disabled={
                                                            register.tabPage <=
                                                            1
                                                        }
                                                        onClick={() =>
                                                            go({
                                                                tabPage:
                                                                    register.tabPage -
                                                                    1,
                                                            })
                                                        }
                                                    >
                                                        <ChevronLeft
                                                            size={16}
                                                        />
                                                    </Button>
                                                    <small>
                                                        {register.tabPage} /{' '}
                                                        {
                                                            person.results
                                                                .lastPage
                                                        }
                                                    </small>
                                                    <Button
                                                        variant="icon"
                                                        size="sm"
                                                        aria-label={t('Next')}
                                                        disabled={
                                                            register.tabPage >=
                                                            person.results
                                                                .lastPage
                                                        }
                                                        onClick={() =>
                                                            go({
                                                                tabPage:
                                                                    register.tabPage +
                                                                    1,
                                                            })
                                                        }
                                                    >
                                                        <ChevronRight
                                                            size={16}
                                                        />
                                                    </Button>
                                                </div>
                                            )}
                                        <Link
                                            className="learning-link"
                                            href={
                                                base +
                                                '/completions/' +
                                                grant.id +
                                                '/transcript'
                                            }
                                        >
                                            <FileText size={16} />
                                            {t('Learning transcript')}
                                        </Link>
                                    </div>
                                )}
                                {register.tab === 'documents' && (
                                    <div className="learning-record-course-detail learning-record-full">
                                        <h3>
                                            {grant.course} · {t('Documents')}
                                        </h3>
                                        {person.documents ? (
                                            <>
                                                <div className="learning-record-data-row">
                                                    <strong>
                                                        {t('Completion record')}
                                                    </strong>
                                                    <span>
                                                        {
                                                            person.documents
                                                                .reference
                                                        }
                                                    </span>
                                                    <small>
                                                        {f.date(
                                                            person.documents
                                                                .recordedAt,
                                                        )}
                                                    </small>
                                                </div>
                                                {person.documents.credentials.map(
                                                    (c) => (
                                                        <div
                                                            className="learning-record-data-row"
                                                            key={c.id}
                                                        >
                                                            <strong>
                                                                {t(
                                                                    'Certificate',
                                                                )}{' '}
                                                                · {c.reference}
                                                            </strong>
                                                            <State
                                                                state={c.status}
                                                            />
                                                            {c.artifactAvailable && (
                                                                <a
                                                                    className="learning-link"
                                                                    href={
                                                                        base +
                                                                        '/completions/' +
                                                                        grant.id +
                                                                        '/certificate/' +
                                                                        c.id
                                                                    }
                                                                >
                                                                    {t(
                                                                        'Download',
                                                                    )}
                                                                </a>
                                                            )}
                                                        </div>
                                                    ),
                                                )}
                                            </>
                                        ) : (
                                            <p className="learning-record-empty">
                                                {t('No completion record')}
                                            </p>
                                        )}
                                        <Link
                                            className="learning-link"
                                            href={
                                                base +
                                                '/completions/' +
                                                grant.id
                                            }
                                        >
                                            <FileText size={16} />
                                            {t('Completion record')}
                                        </Link>
                                        <Link
                                            className="learning-link"
                                            href={
                                                base +
                                                '/completions/' +
                                                grant.id +
                                                '/transcript'
                                            }
                                        >
                                            <FileText size={16} />
                                            {t('Learning transcript')}
                                        </Link>
                                    </div>
                                )}
                                {register.tab === 'history' && (
                                    <div className="learning-record-course-detail learning-record-full">
                                        <h3>
                                            {grant.course} ·{' '}
                                            {t('Access history')}
                                        </h3>
                                        {person.history.length ? (
                                            person.history.map((e) => (
                                                <article
                                                    className="learning-record-event"
                                                    key={e.id}
                                                >
                                                    <State state={e.from} />{' '}
                                                    <ChevronRight size={14} />{' '}
                                                    <State state={e.to} />
                                                    <small>
                                                        {f.dateTime(e.at)}
                                                    </small>
                                                    <p>{e.reason}</p>
                                                </article>
                                            ))
                                        ) : (
                                            <p className="learning-record-empty">
                                                {t(
                                                    'No access changes recorded',
                                                )}
                                            </p>
                                        )}
                                        {person.historyLastPage > 1 && (
                                            <div className="learning-record-pagination">
                                                <Button
                                                    variant="icon"
                                                    size="sm"
                                                    aria-label={t('Previous')}
                                                    disabled={
                                                        register.tabPage <= 1
                                                    }
                                                    onClick={() =>
                                                        go({
                                                            tabPage:
                                                                register.tabPage -
                                                                1,
                                                        })
                                                    }
                                                >
                                                    <ChevronLeft size={16} />
                                                </Button>
                                                <small>
                                                    {register.tabPage} /{' '}
                                                    {person.historyLastPage}
                                                </small>
                                                <Button
                                                    variant="icon"
                                                    size="sm"
                                                    aria-label={t('Next')}
                                                    disabled={
                                                        register.tabPage >=
                                                        person.historyLastPage
                                                    }
                                                    onClick={() =>
                                                        go({
                                                            tabPage:
                                                                register.tabPage +
                                                                1,
                                                        })
                                                    }
                                                >
                                                    <ChevronRight size={16} />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </section>
                        </Panel>
                    </div>
                ) : (
                    <Panel title={t('Learner records')}>
                        <p className="learning-record-empty">
                            {t('No learner records')}
                        </p>
                    </Panel>
                )}
            </div>
            {decision && grant && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t(
                        decision === 'resume'
                            ? 'Resume access'
                            : 'Suspend access',
                    )}
                    onRequestClose={() => {
                        if (!busy) setDecision(null);
                    }}
                >
                    <h2>
                        {t(
                            decision === 'resume'
                                ? 'Resume access'
                                : 'Suspend access',
                        )}
                    </h2>
                    <p>{grant.course}</p>
                    <p>{t('Only this course is affected.')}</p>
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            setBusy(true);
                            setError('');
                            router.post(
                                base +
                                    '/offerings/grants/' +
                                    grant.id +
                                    '/change',
                                { decision, reason },
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setDecision(null),
                                    onError: (errors) =>
                                        setError(
                                            String(
                                                errors.grant ??
                                                    errors.reason ??
                                                    t('Unable to save changes'),
                                            ),
                                        ),
                                    onFinish: () => setBusy(false),
                                },
                            );
                        }}
                    >
                        <label>
                            {t('Reason (required)')}
                            <textarea
                                required
                                maxLength={500}
                                rows={3}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </label>
                        {error && <p role="alert">{error}</p>}
                        <div className="learning-record-actions">
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={() => setDecision(null)}
                                disabled={busy}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                variant="primary"
                                disabled={busy || !reason.trim()}
                            >
                                {t(
                                    decision === 'resume'
                                        ? 'Resume access'
                                        : 'Suspend access',
                                )}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </main>
    );
}
