import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ClipboardCheck,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    CalendarDays,
    Scale,
    Search,
    MessageSquare,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { RichText } from '@/components/design-system/RichEditor';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { useState, useEffect, useRef } from 'react';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-marking-workbench.css';
type Row = {
    id: number;
    state: string;
    locale: string;
    released_at: string | null;
    submitted_at: string;
    offering: string;
    title: string;
    name: string;
};
type Selected = {
    id: number;
    title: string;
    state: 'pending_marking' | 'graded';
    locale: string;
    name: string;
    submittedAt: string | null;
    questions: {
        id: string;
        type: string;
        prompt: string;
        answer: string | null;
        evidence: { key: string; name: string; bytes: number } | null;
        rubric: { id: string; label: string; weight: number }[];
    }[];
    marks: Record<string, Record<string, number>> | null;
    feedback: string | null;
    score: number | null;
    passed: boolean | null;
    released: boolean;
    gradeRevision: number;
    originalScore: number | null;
    corrections: {
        revision: number;
        score: number;
        reason: string;
        createdAt: string;
    }[];
};
function initials(name: string) {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => Array.from(part)[0]?.toUpperCase())
        .join('');
}
type Filters = {
    search: string;
    status: string;
    locale: string;
    kind: string;
    offering: number | null;
};
type FilterOptions = {
    offerings: { id: number; title: string }[];
    locales: string[];
};
function MarkAttempt({
    row,
    base,
    canRelease,
    previous,
    next,
}: {
    row: Selected;
    previous: string | null;
    next: string | null;
    base: string;
    canRelease: boolean;
}) {
    const { t } = useT(),
        f = useFormat(),
        form = useForm<{
            marks: Record<string, Record<string, number>>;
            feedback: string;
            reason: string;
            revision: number;
        }>({
            marks: row.marks ?? {},
            feedback: row.feedback ?? '',
            reason: '',
            revision: row.gradeRevision,
        }),
        [release, setRelease] = useState(false),
        [correcting, setCorrecting] = useState(false),
        [confirmCorrection, setConfirmCorrection] = useState(false);
    const [leave, setLeave] = useState<string | null>(null);
    const allow = useRef(false);
    useEffect(() => {
        if (!form.isDirty) return;
        const off = router.on('before', ({ detail: { visit } }) => {
            if (visit.method !== 'get' || visit.prefetch) return;
            if (allow.current) {
                allow.current = false;
                return;
            }
            const url = new URL(visit.url, window.location.origin);
            if (url.origin !== window.location.origin) return false;
            setLeave(url.pathname + url.search + url.hash);
            return false;
        });
        const unload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', unload);
        return () => {
            off();
            window.removeEventListener('beforeunload', unload);
        };
    }, [form.isDirty]);

    return (
        <section className="learning-marking-selected">
            {leave && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Discard unsaved changes?')}
                    onRequestClose={() => setLeave(null)}
                >
                    <h2>{t('Discard unsaved changes?')}</h2>
                    <p>{t('Your unsaved changes will be lost.')}</p>
                    <div className="learning-actions">
                        <Button onClick={() => setLeave(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() => {
                                const target = leave;
                                setLeave(null);
                                allow.current = true;
                                router.visit(target);
                            }}
                        >
                            {t('Discard changes')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}

            <form
                className="learning-marking-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (correcting) setConfirmCorrection(true);
                    else if (row.state === 'pending_marking')
                        form.post(base + '/' + row.id + '/mark');
                }}
            >
                <div className="learning-marking-submissions">
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <ClipboardCheck size={18} />
                                {row.title}
                            </span>
                        }
                        actions={
                            <div className="learning-toolbar">
                                {previous && (
                                    <Link
                                        aria-label={t('Previous submission')}
                                        className="learning-link"
                                        href={previous}
                                    >
                                        <ChevronLeft size={17} />
                                    </Link>
                                )}
                                {next && (
                                    <Link
                                        aria-label={t('Next submission')}
                                        className="learning-link"
                                        href={next}
                                    >
                                        <ChevronRight size={17} />
                                    </Link>
                                )}
                            </div>
                        }
                    >
                        <div className="learning-marking-person">
                            <span className="learning-marking-avatar">
                                {initials(row.name)}
                            </span>
                            <span>
                                <strong>{row.name}</strong>
                                <small>
                                    {row.locale.toUpperCase()}{' '}
                                    {row.submittedAt &&
                                        ' · ' + f.date(row.submittedAt)}
                                </small>
                            </span>
                            <span
                                className="learning-marking-state"
                                data-state={
                                    row.released ? 'released' : row.state
                                }
                            >
                                {t(
                                    row.released
                                        ? 'Released'
                                        : row.state === 'pending_marking'
                                          ? 'Awaiting marking'
                                          : 'Awaiting release',
                                )}
                            </span>
                        </div>
                        {row.questions.map((q, index) => (
                            <section
                                className="learning-question learning-submission-answer"
                                key={q.id}
                            >
                                <small>
                                    {t('Question')} {index + 1}
                                </small>
                                <strong>{q.prompt}</strong>
                                {q.type === 'file' ? (
                                    q.evidence ? (
                                        <a
                                            className="learning-link"
                                            href={
                                                base +
                                                '/' +
                                                row.id +
                                                '/evidence/' +
                                                q.evidence.key
                                            }
                                        >
                                            {t('Download evidence')}:{' '}
                                            {q.evidence.name}
                                        </a>
                                    ) : (
                                        <p>{t('Evidence unavailable')}</p>
                                    )
                                ) : q.type === 'rich' ? (
                                    <RichText value={q.answer ?? ''} />
                                ) : (
                                    <p>{q.answer}</p>
                                )}

                                {q.rubric.length === 0 && (
                                    <small>{t('Automatically scored')}</small>
                                )}
                            </section>
                        ))}
                    </Panel>
                </div>
                <div className="learning-marking-inspector">
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <Scale size={18} />
                                {t('Scoring rubric')}
                            </span>
                        }
                    >
                        {row.questions.filter((q) => q.rubric.length > 0)
                            .length === 0 && <p>{t('Automatically scored')}</p>}
                        {row.questions
                            .filter((q) => q.rubric.length > 0)
                            .map((q) => (
                                <section
                                    className="learning-marking-rubric"
                                    key={q.id}
                                >
                                    <strong>{q.prompt}</strong>
                                    {q.rubric.map((r) => (
                                        <div
                                            className="learning-marking-criterion learning-form"
                                            key={r.id}
                                        >
                                            <span>
                                                {r.label}
                                                <small>
                                                    {r.weight / 100}%{' '}
                                                    {t('Weight')}
                                                </small>
                                            </span>
                                            <label>
                                                {t('Score')} (%)
                                                <input
                                                    type="number"
                                                    required
                                                    min={0}
                                                    max={100}
                                                    step={0.01}
                                                    disabled={
                                                        row.state ===
                                                            'graded' &&
                                                        !correcting
                                                    }
                                                    value={
                                                        form.data.marks[q.id]?.[
                                                            r.id
                                                        ] === undefined
                                                            ? ''
                                                            : form.data.marks[
                                                                  q.id
                                                              ][r.id] / 100
                                                    }
                                                    onChange={(e) => {
                                                        const raw =
                                                            e.target.value;
                                                        const next = {
                                                            ...form.data.marks[
                                                                q.id
                                                            ],
                                                        };
                                                        if (raw === '')
                                                            delete next[r.id];
                                                        else
                                                            next[r.id] =
                                                                Math.round(
                                                                    Number(
                                                                        raw,
                                                                    ) * 100,
                                                                );
                                                        form.setData('marks', {
                                                            ...form.data.marks,
                                                            [q.id]: next,
                                                        });
                                                    }}
                                                />
                                            </label>
                                        </div>
                                    ))}
                                </section>
                            ))}
                        <div className="learning-marking-rubric-total">
                            <span>{t('Criteria marked')}</span>
                            <strong>
                                {row.questions.reduce(
                                    (sum, q) =>
                                        sum +
                                        q.rubric.filter(
                                            (r) =>
                                                form.data.marks[q.id]?.[
                                                    r.id
                                                ] !== undefined,
                                        ).length,
                                    0,
                                )}{' '}
                                /{' '}
                                {row.questions.reduce(
                                    (sum, q) => sum + q.rubric.length,
                                    0,
                                )}
                            </strong>
                        </div>
                    </Panel>
                    <Panel
                        title={
                            <span className="learning-card-title">
                                <MessageSquare size={18} />
                                {t('Feedback')}
                            </span>
                        }
                    >
                        <div className="learning-form">
                            <label>
                                <span className="sr-only">{t('Feedback')}</span>
                                <textarea
                                    aria-label={t('Feedback')}
                                    rows={4}
                                    maxLength={16000}
                                    readOnly={
                                        row.state === 'graded' && !correcting
                                    }
                                    value={form.data.feedback}
                                    onChange={(e) =>
                                        form.setData('feedback', e.target.value)
                                    }
                                />
                            </label>
                            {correcting && (
                                <label>
                                    {t('Reason for correction')}
                                    <textarea
                                        aria-label={t('Reason for correction')}
                                        required
                                        maxLength={1000}
                                        rows={2}
                                        value={form.data.reason}
                                        onChange={(e) =>
                                            form.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                            {Object.values(form.errors).map((error, i) => (
                                <p key={i} role="alert">
                                    {typeof error === 'string' ? error : ''}
                                </p>
                            ))}
                            {correcting ? (
                                <div className="learning-actions">
                                    <Button
                                        onClick={() => {
                                            form.reset();
                                            setCorrecting(false);
                                        }}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        variant="primary"
                                        type="submit"
                                        loading={form.processing}
                                    >
                                        {t('Review correction')}
                                    </Button>
                                </div>
                            ) : row.state === 'pending_marking' ? (
                                <div className="learning-actions">
                                    <Button
                                        variant="primary"
                                        type="submit"
                                        loading={form.processing}
                                    >
                                        {t('Finalize marking')}
                                    </Button>
                                </div>
                            ) : (
                                <div className="learning-toolbar">
                                    <strong>
                                        {row.score === null
                                            ? ''
                                            : f.number(row.score / 100) + '%'}
                                    </strong>
                                    {row.passed !== null && (
                                        <span>
                                            {t(
                                                row.passed
                                                    ? 'Passed'
                                                    : 'Not passed',
                                            )}
                                        </span>
                                    )}
                                    <span className="learning-spacer" />
                                    {canRelease &&
                                        row.released &&
                                        row.gradeRevision < 100 && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setCorrecting(true)
                                                }
                                            >
                                                {t('Correct grade')}
                                            </Button>
                                        )}
                                    {row.released ? (
                                        <span>
                                            <CheckCircle2 size={15} />{' '}
                                            {t('Released')}
                                        </span>
                                    ) : canRelease ? (
                                        <Button
                                            variant="primary"
                                            onClick={() => setRelease(true)}
                                        >
                                            {t('Release result')}
                                        </Button>
                                    ) : (
                                        <span>
                                            {t('Awaiting results release')}
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>
                    </Panel>
                </div>
            </form>
            {row.corrections.length > 0 && (
                <section className="learning-question">
                    <h3>{t('Grade history')}</h3>
                    <p>
                        {t('Original grade')}:{' '}
                        {f.number((row.originalScore ?? 0) / 100)}%
                    </p>
                    {row.corrections.map((correction) => (
                        <div
                            key={correction.revision}
                            className="learning-question"
                        >
                            <strong>{f.number(correction.score / 100)}%</strong>{' '}
                            · {f.date(correction.createdAt)}
                            <p>{correction.reason}</p>
                        </div>
                    ))}
                </section>
            )}
            {confirmCorrection && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Review correction')}
                    onRequestClose={() => setConfirmCorrection(false)}
                >
                    <h2>{t('Review correction')}</h2>
                    <p>
                        {t(
                            'The original grade stays in the record. The learner will see the corrected result and feedback.',
                        )}
                    </p>
                    <div className="learning-actions">
                        <Button onClick={() => setConfirmCorrection(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            loading={form.processing}
                            onClick={() =>
                                form.post(base + '/' + row.id + '/correct', {
                                    onSuccess: () => {
                                        setConfirmCorrection(false);
                                        setCorrecting(false);
                                    },
                                    onError: () => setConfirmCorrection(false),
                                })
                            }
                        >
                            {t('Release correction')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
            {release && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Release result')}
                    onRequestClose={() => setRelease(false)}
                >
                    <h2>{t('Release result')}</h2>
                    <p>
                        {t(
                            'The learner will be able to view this grade and feedback.',
                        )}
                    </p>
                    <div className="learning-actions">
                        <Button onClick={() => setRelease(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() =>
                                router.post(
                                    base + '/' + row.id + '/release',
                                    {},
                                    { onSuccess: () => setRelease(false) },
                                )
                            }
                        >
                            {t('Release result')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
        </section>
    );
}
export default function Marking({
    organization,
    queue,
    selected,
    canRelease,
    filters,
    filterOptions,
}: {
    organization: Organization;
    filters: Filters;
    filterOptions: FilterOptions;
    canRelease: boolean;
    queue: { rows: Row[]; total: number; page: number; lastPage: number };
    selected: Selected | null;
}) {
    const { t } = useT(),
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning/marking';
    const [search, setSearch] = useState(filters.search);
    const route = (
        patch: Partial<Filters & { page: number; attempt: number | null }> = {},
    ) => {
        const next = { ...filters, page: queue.page, ...patch };
        const params = new URLSearchParams();
        for (const [key, value] of Object.entries(next)) {
            if (value !== null && value !== '') params.set(key, String(value));
        }
        return base + '?' + params.toString();
    };
    const change = (patch: Partial<Filters>) =>
        router.visit(route({ ...patch, page: 1, attempt: null }));
    const position = queue.rows.findIndex((row) => row.id === selected?.id);
    return (
        <div className="learning-workspace">
            <Head title={t('Marking')} />
            {canRelease && (
                <div className="learning-toolbar">
                    <Link
                        className="learning-link"
                        href={'/work/' + organization.slug + '/learning'}
                    >
                        {t('Learning')}
                    </Link>
                    <span className="learning-spacer" />
                    <Link
                        className="learning-link"
                        href={
                            '/work/' +
                            organization.slug +
                            '/learning/assessments'
                        }
                    >
                        {t('Assessments')}
                    </Link>
                </div>
            )}
            <div className="learning-marking-toolbar">
                <div className="learning-marking-title">
                    <span className="v-icon-tile tone-warning">
                        <ClipboardCheck size={20} />
                    </span>
                    <strong>{t('Marking')}</strong>
                    <small>
                        {queue.total} {t('Submissions')}
                    </small>
                </div>
                <form
                    className="learning-marking-search learning-inline"
                    onSubmit={(e) => {
                        e.preventDefault();
                        change({ search });
                    }}
                >
                    <input
                        type="search"
                        aria-label={t('Search submissions')}
                        placeholder={t('Search submissions')}
                        value={search}
                        maxLength={120}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <Button
                        type="submit"
                        variant="icon"
                        aria-label={t('Search')}
                    >
                        <Search size={17} />
                    </Button>
                </form>
                <Combobox
                    label={t('Offering')}
                    value={
                        filters.offering === null
                            ? ''
                            : String(filters.offering)
                    }
                    options={[
                        { value: '', label: t('All offerings') },
                        ...filterOptions.offerings.map((o) => ({
                            value: String(o.id),
                            label: o.title,
                        })),
                    ]}
                    onChange={(value) =>
                        change({ offering: value ? Number(value) : null })
                    }
                />
                <Combobox
                    label={t('Assessment type')}
                    value={filters.kind}
                    options={[
                        { value: '', label: t('All types') },
                        {
                            value: 'diagnostic',
                            label: t('Diagnostic assessment'),
                        },
                        {
                            value: 'formative',
                            label: t('Formative assessment'),
                        },
                        {
                            value: 'summative',
                            label: t('Summative assessment'),
                        },
                    ]}
                    onChange={(kind) => change({ kind })}
                />
                <Combobox
                    label={t('Content language')}
                    value={filters.locale}
                    options={[
                        { value: '', label: t('All languages') },
                        ...filterOptions.locales.map((value) => ({
                            value,
                            label: value.toUpperCase(),
                        })),
                    ]}
                    onChange={(locale) => change({ locale })}
                />
                <Combobox
                    label={t('Status')}
                    value={filters.status}
                    options={[
                        { value: '', label: t('All statuses') },
                        { value: 'pending', label: t('Awaiting marking') },
                        { value: 'unreleased', label: t('Awaiting release') },
                        { value: 'released', label: t('Released') },
                    ]}
                    onChange={(status) => change({ status })}
                />
                <Button
                    size="sm"
                    onClick={() => {
                        setSearch('');
                        change({
                            search: '',
                            status: '',
                            locale: '',
                            kind: '',
                            offering: null,
                        });
                    }}
                >
                    {t('Clear filters')}
                </Button>
            </div>
            <div className="learning-marking-workbench">
                <Panel
                    className="learning-marking-queue"
                    title={
                        <span className="learning-card-title">
                            <ClipboardCheck size={17} />
                            {t('Marking queue')}
                        </span>
                    }
                >
                    {queue.rows.length === 0 ? (
                        <p>
                            {t(
                                filters.search ||
                                    filters.locale ||
                                    filters.kind ||
                                    filters.status ||
                                    filters.offering
                                    ? 'No matching items'
                                    : 'No submitted assessments yet.',
                            )}
                        </p>
                    ) : (
                        <ul className="learning-offering-list">
                            {queue.rows.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        className={
                                            selected?.id === row.id
                                                ? 'is-selected'
                                                : ''
                                        }
                                        href={route({ attempt: row.id })}
                                    >
                                        <span className="learning-marking-avatar">
                                            {initials(row.name)}
                                        </span>
                                        <span className="learning-marking-queue-details">
                                            <strong>{row.name}</strong>
                                            <small>
                                                {row.title} ·{' '}
                                                {row.locale.toUpperCase()}
                                            </small>
                                            <small>{row.offering}</small>
                                            <small>
                                                <CalendarDays size={12} />
                                                {f.date(row.submitted_at)}
                                            </small>
                                            <span
                                                className="learning-marking-state"
                                                data-state={
                                                    row.released_at
                                                        ? 'released'
                                                        : row.state
                                                }
                                            >
                                                {t(
                                                    row.state ===
                                                        'pending_marking'
                                                        ? 'Awaiting marking'
                                                        : row.released_at
                                                          ? 'Released'
                                                          : 'Awaiting release',
                                                )}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="learning-actions">
                        <Button
                            size="sm"
                            disabled={queue.page <= 1}
                            onClick={() =>
                                router.visit(route({ page: queue.page - 1 }))
                            }
                        >
                            {t('Previous')}
                        </Button>
                        <small>
                            {queue.page} / {queue.lastPage}
                        </small>
                        <Button
                            size="sm"
                            disabled={queue.page >= queue.lastPage}
                            onClick={() =>
                                router.visit(route({ page: queue.page + 1 }))
                            }
                        >
                            {t('Next')}
                        </Button>
                    </div>
                </Panel>
                {selected ? (
                    <MarkAttempt
                        key={
                            selected.id +
                            ':' +
                            selected.state +
                            ':' +
                            selected.released +
                            ':' +
                            selected.gradeRevision
                        }
                        row={selected}
                        base={base}
                        canRelease={canRelease}
                        previous={
                            position > 0
                                ? route({
                                      attempt: queue.rows[position - 1].id,
                                  })
                                : null
                        }
                        next={
                            position >= 0 && position < queue.rows.length - 1
                                ? route({
                                      attempt: queue.rows[position + 1].id,
                                  })
                                : null
                        }
                    />
                ) : (
                    <Panel title={t('Assessment feedback')}>
                        <p>
                            {t(
                                'Select a submitted assessment to review the evidence.',
                            )}
                        </p>
                    </Panel>
                )}
            </div>
        </div>
    );
}
