import { Head, Link, router, useForm } from '@inertiajs/react';
import { ClipboardCheck, CheckCircle2 } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { RichText } from '@/components/design-system/RichEditor';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { useState } from 'react';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
type Row = {
    id: number;
    state: string;
    locale: string;
    released_at: string | null;
    submitted_at: string;
    title: string;
    name: string;
};
type Selected = {
    id: number;
    title: string;
    state: 'pending_marking' | 'graded';
    locale: string;
    name: string;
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
function MarkAttempt({
    row,
    base,
    canRelease,
}: {
    row: Selected;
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
    return (
        <Panel
            title={row.title}
            description={row.name + ' · ' + row.locale.toUpperCase()}
        >
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (correcting) setConfirmCorrection(true);
                    else if (row.state === 'pending_marking')
                        form.post(base + '/' + row.id + '/mark');
                }}
            >
                {row.questions.map((q) => (
                    <section className="learning-question" key={q.id}>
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
                                    {t('Download evidence')}: {q.evidence.name}
                                </a>
                            ) : (
                                <p>{t('Evidence unavailable')}</p>
                            )
                        ) : q.type === 'rich' ? (
                            <RichText value={q.answer ?? ''} />
                        ) : (
                            <p>{q.answer}</p>
                        )}
                        {q.rubric.length === 0 ? (
                            <small>{t('Automatically scored')}</small>
                        ) : (
                            <div className="learning-form">
                                {q.rubric.map((r) => (
                                    <div
                                        className="learning-rubric-row"
                                        key={r.id}
                                    >
                                        <span>
                                            {r.label} · {r.weight / 100}%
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
                                                    row.state === 'graded' &&
                                                    !correcting
                                                }
                                                value={
                                                    form.data.marks[q.id]?.[
                                                        r.id
                                                    ] === undefined
                                                        ? ''
                                                        : form.data.marks[q.id][
                                                              r.id
                                                          ] / 100
                                                }
                                                onChange={(e) =>
                                                    form.setData('marks', {
                                                        ...form.data.marks,
                                                        [q.id]: {
                                                            ...form.data.marks[
                                                                q.id
                                                            ],
                                                            [r.id]: Math.round(
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ) * 100,
                                                            ),
                                                        },
                                                    })
                                                }
                                            />
                                        </label>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                ))}
                <label>
                    {t('Feedback')}
                    <textarea
                        aria-label={t('Feedback')}
                        rows={4}
                        maxLength={16000}
                        readOnly={row.state === 'graded' && !correcting}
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
                                form.setData('reason', e.target.value)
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
                                {t(row.passed ? 'Passed' : 'Not passed')}
                            </span>
                        )}
                        <span className="learning-spacer" />
                        {canRelease &&
                            row.released &&
                            row.gradeRevision < 100 && (
                                <Button
                                    size="sm"
                                    onClick={() => setCorrecting(true)}
                                >
                                    {t('Correct grade')}
                                </Button>
                            )}
                        {row.released ? (
                            <span>
                                <CheckCircle2 size={15} /> {t('Released')}
                            </span>
                        ) : canRelease ? (
                            <Button
                                variant="primary"
                                onClick={() => setRelease(true)}
                            >
                                {t('Release result')}
                            </Button>
                        ) : (
                            <span>{t('Awaiting results release')}</span>
                        )}
                    </div>
                )}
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
        </Panel>
    );
}
export default function Marking({
    organization,
    queue,
    selected,
    canRelease,
}: {
    organization: Organization;
    canRelease: boolean;
    queue: { rows: Row[]; total: number; page: number; lastPage: number };
    selected: Selected | null;
}) {
    const { t } = useT(),
        base = '/work/' + organization.slug + '/learning/marking';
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
            <div className="learning-assessment-columns">
                <Panel
                    title={
                        <span className="learning-card-title">
                            <ClipboardCheck size={17} />
                            {t('Marking queue')}
                        </span>
                    }
                >
                    {queue.rows.length === 0 ? (
                        <p>{t('No submitted assessments yet.')}</p>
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
                                        href={base + '?attempt=' + row.id}
                                    >
                                        <strong>{row.name}</strong>
                                        <small>
                                            {row.title} ·{' '}
                                            {row.locale.toUpperCase()}
                                        </small>
                                        <small>
                                            {t(
                                                row.state === 'pending_marking'
                                                    ? 'Awaiting marking'
                                                    : row.released_at
                                                      ? 'Released'
                                                      : 'Awaiting release',
                                            )}
                                        </small>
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
                                router.get(base, { page: queue.page - 1 })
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
                                router.get(base, { page: queue.page + 1 })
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
                            selected.released
                        }
                        row={selected}
                        base={base}
                        canRelease={canRelease}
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
