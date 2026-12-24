import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { ArrowRight, BriefcaseBusiness, Plus } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { field } from '@/lib/form';
import { HelpTip } from '@/components/design-system/HelpTip';
import { OwnerPicker } from './Onboarding';
import {
    lines,
    money,
    stageName,
    today,
    type Candidate,
    type Ctx,
    type Job,
} from './people-model';
import { actionIcons } from '@/components/design-system/actionIcons';

const openJob = (j: Job) =>
    j.status === 'Published' && (!j.closing || j.closing >= today());
const candidateStatus = (j: Job) =>
    openJob(j) ? 'Open' : j.status === 'Published' ? 'Expired' : j.status;

export function Hiring({ c, board }: { c: Ctx; board: boolean }) {
    const { hr } = c;
    const f = useFormat();
    const { t } = useT();
    const positionStatusLabel = (status: string) =>
        status === 'Open'
            ? t('Hiring status: Open')
            : status === 'Closed'
              ? t('Hiring status: Closed')
              : t(status);
    const [page, setPage] = useState<'list' | 'role' | 'apply' | 'candidate'>(
        'list',
    );
    const [roleId, setRole] = useState<number | null>(null);
    const [id, setId] = useState<number | null>(null);
    const [error, setError] = useState('');
    const job = c.jobs.find((r) => r.id === roleId);
    const applicant = c.candidates.find((x) => x.id === id);
    const applications = c.candidates.filter(
        (x) => !roleId || x.job === roleId,
    );
    const visit = (
        next: typeof page,
        role: number | null = null,
        candidate: number | null = null,
    ) => {
        setError('');
        setRole(role);
        setId(candidate);
        setPage(next);
    };
    const back = (
        <button className="suite-btn" onClick={() => visit('list')}>
            {board ? t('Return to open roles') : t('Return to hiring')}
        </button>
    );
    if (hr && page === 'role')
        return (
            <section className="suite-card">
                <div className="suite-head">
                    <h2>{job ? t('Edit position') : t('Create a position')}</h2>
                    {back}
                </div>
                <p className="suite-muted">
                    {t(
                        'Name each stage and each assessment criterion on its own line. The interview plan locks when the first application arrives.',
                    )}
                </p>
                <form
                    className="suite-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const f = new FormData(e.currentTarget);
                        const text = (key: string) => field(f, key).trim();
                        const stages = lines(text('stages'));
                        const criteria = lines(text('criteria'));
                        if (
                            !text('title') ||
                            !text('description') ||
                            !stages.length ||
                            !criteria.length ||
                            stages.length > 30 ||
                            criteria.length > 30
                        )
                            return setError(
                                'Complete the position and use one to 30 distinct stages and criteria.',
                            );
                        c.post(
                            job ? '/roles/' + job.id : '/roles',
                            {
                                title: text('title'),
                                unit_id: text('unit'),
                                location_id: text('location') || null,
                                closing: text('closing') || null,
                                description: text('description'),
                                stages: stages.join('\n'),
                                criteria: criteria.join('\n'),
                            },
                            (ok, message) =>
                                ok
                                    ? visit('list', job?.id ?? null)
                                    : setError(message),
                        );
                    }}
                >
                    <label>
                        {t('Job title')}
                        <input
                            required
                            name="title"
                            defaultValue={job?.title}
                            maxLength={100}
                        />
                    </label>
                    <label>
                        {t('Department')}
                        <select
                            required
                            name="unit"
                            defaultValue={job?.unit_id ?? ''}
                        >
                            <option value="">{t('Choose a department')}</option>
                            {c.units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Location')}
                        <select
                            required
                            name="location"
                            defaultValue={
                                job?.location_id ?? c.locations[0]?.id ?? ''
                            }
                        >
                            {c.locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Closing date (optional)')}
                        <input
                            type="date"
                            name="closing"
                            defaultValue={job?.closing}
                        />
                    </label>
                    <label className="wide">
                        {t('Job description and essential requirements')}
                        <textarea
                            name="description"
                            rows={4}
                            required
                            defaultValue={job?.description}
                        />
                    </label>
                    <label>
                        {t('Interview stages')}
                        <textarea
                            required
                            name="stages"
                            rows={4}
                            readOnly={!!job && applications.length > 0}
                            defaultValue={(
                                job?.stages.map((s) => s.name) ?? [
                                    'Role fit',
                                    'Technical exercise',
                                    'Panel discussion',
                                ]
                            ).join('\n')}
                        />
                    </label>
                    <label>
                        {t('Assessment criteria')}
                        <textarea
                            required
                            name="criteria"
                            rows={4}
                            readOnly={!!job && applications.length > 0}
                            defaultValue={(
                                job?.criteria ?? [
                                    'Relevant experience',
                                    'Quality of work',
                                    'Clear communication',
                                ]
                            ).join('\n')}
                        />
                    </label>
                    {error && <p role="alert">{error}</p>}
                    <div className="wide">
                        <button className="suite-btn primary">
                            {job ? t('Save position') : t('Save draft')}
                        </button>
                    </div>
                </form>
            </section>
        );
    if (hr && page === 'apply' && job)
        return (
            <section className="suite-card">
                <div className="suite-head">
                    <h2>Application · {job.title}</h2>
                    {back}
                </div>
                <p className="suite-muted">
                    {t('Record an application received for this role.')}
                </p>
                <form
                    className="suite-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const f = new FormData(e.currentTarget);
                        const text = (k: string) => field(f, k).trim();
                        if (!text('name') || !text('source'))
                            return setError(
                                'Enter the applicant’s name and source.',
                            );
                        if (
                            applications.some(
                                (x) =>
                                    x.job === job.id &&
                                    x.email.toLowerCase() ===
                                        text('email').toLowerCase(),
                            )
                        )
                            return setError(
                                'This person has already applied for this position.',
                            );
                        c.post(
                            '/vacancies/' + job.id + '/applications',
                            {
                                full_name: text('name'),
                                email: text('email'),
                                source: text('source'),
                                portfolio: text('portfolio'),
                            },
                            (ok, message) =>
                                ok ? visit('list', job.id) : setError(message),
                        );
                    }}
                >
                    <label>
                        {t('Applicant name')}
                        <input required name="name" />
                    </label>
                    <label>
                        {t('Email address')}
                        <input required type="email" name="email" />
                    </label>
                    <label>
                        Source
                        <input
                            name="source"
                            required
                            defaultValue="Direct application"
                        />
                    </label>
                    <label>
                        CV or portfolio reference
                        <input
                            name="portfolio"
                            placeholder={t('Record ID or link')}
                        />
                    </label>
                    {error && <p role="alert">{error}</p>}
                    <div className="wide">
                        <button className="suite-btn primary">
                            {t('Record application')}
                        </button>
                    </div>
                </form>
            </section>
        );
    if (hr && page === 'candidate' && job && applicant)
        return (
            <>
                <div className="suite-row">
                    {back}
                    <button
                        className="suite-btn"
                        onClick={() => visit('list', job.id)}
                    >
                        {t('Other applicants')}
                    </button>
                </div>
                <ReviewCandidate
                    key={
                        applicant.id +
                        '-' +
                        applicant.stage +
                        '-' +
                        applicant.status
                    }
                    c={c}
                    job={job}
                    a={applicant}
                />
            </>
        );
    if (board)
        return (
            <>
                <div className="suite-head">
                    <h2>{t('Open roles')}</h2>
                    <a className="suite-btn" href="/en/careers/">
                        {t('View public careers')} <ArrowRight size={15} />
                    </a>
                </div>
                {!c.jobs.some(openJob) && (
                    <div className="suite-card">
                        {t(
                            'No positions are open. Published opportunities appear here until their closing date.',
                        )}
                    </div>
                )}
                <div className="suite-grid">
                    {c.jobs.filter(openJob).map((r) => (
                        <article className="suite-card" key={r.id}>
                            <span className="suite-muted">
                                {r.unit} · {r.location}
                            </span>
                            <h3>{r.title}</h3>
                            <p className="hr-preserve">{r.description}</p>
                            <p>
                                {t('Interviews')} ·{' '}
                                {r.stages.map((s) => s.name).join(' → ')}
                            </p>
                            <p className="suite-muted">
                                {r.closing
                                    ? t('Apply by :date', {
                                          date: f.date(r.closing),
                                      })
                                    : t('Open until filled')}{' '}
                                {t('· Apply on the careers page.')}
                            </p>
                            {hr && (
                                <button
                                    className="suite-btn primary"
                                    onClick={() => visit('apply', r.id)}
                                >
                                    {t('Record application')}
                                </button>
                            )}
                        </article>
                    ))}
                </div>
            </>
        );
    if (!hr) return null;
    const publish = (items: Job[], status: 'open' | 'closed') =>
        c.post(
            '/roles-status',
            { ids: items.map((r) => r.id), status },
            (ok, message) => setError(ok ? '' : message),
        );
    return (
        <>
            <div className="suite-head">
                <div className="suite-row">
                    <h2>{t('Hiring pipeline')}</h2>
                    <HelpTip
                        label={t('Hiring process')}
                        ariaLabel={t('Help with Hiring process')}
                    >
                        {t(
                            'Publish a position, review applications and record interview evidence. On acceptance, choose the manager and onboarding owner before creating the employee record.',
                        )}
                    </HelpTip>
                </div>
                <div className="suite-row">
                    <a className="suite-btn" href="/en/careers/">
                        {t('View public careers')} <ArrowRight size={15} />
                    </a>
                    <button
                        className="suite-btn primary"
                        onClick={() => visit('role')}
                    >
                        <Plus size={16} />
                        {t('New position')}
                    </button>
                </div>
            </div>
            {error && <p role="alert">{error}</p>}
            <div className="suite-stats">
                {(
                    [
                        ['Open roles', c.jobs.filter(openJob).length],
                        [
                            'In review',
                            c.candidates.filter((x) => x.status === 'In review')
                                .length,
                        ],
                        [
                            'Offers',
                            c.candidates.filter((x) => x.status === 'Offer')
                                .length,
                        ],
                        [
                            'Hired',
                            c.candidates.filter((x) => x.status === 'Hired')
                                .length,
                        ],
                    ] as const
                ).map(([label, n]) => (
                    <div key={label}>
                        <small>{t(label)}</small>
                        <strong>{n}</strong>
                    </div>
                ))}
            </div>
            <DataTable
                title="Positions"
                heading={<strong>{t('Positions')}</strong>}
                rows={c.jobs}
                columns={[
                    {
                        key: 'role',
                        label: 'Position',
                        value: (r) => r.title,
                        render: (r) => (
                            <button
                                className="hr-link"
                                onClick={() => visit('list', r.id)}
                            >
                                {r.title}
                            </button>
                        ),
                    },
                    {
                        key: 'unit',
                        label: 'Department',
                        value: (r) => r.unit,
                        filter: true,
                    },
                    {
                        key: 'status',
                        label: 'Status',
                        value: candidateStatus,
                        render: (job) =>
                            positionStatusLabel(candidateStatus(job)),
                        facetLabel: positionStatusLabel,
                        filter: true,
                    },
                    {
                        key: 'close',
                        label: 'Closing date',
                        value: (r) => r.closing || 'Rolling',
                    },
                    {
                        key: 'count',
                        label: 'Applicants',
                        value: (r) =>
                            c.candidates.filter((x) => x.job === r.id).length,
                    },
                ]}
                actions={(r) => [
                    {
                        icon: actionIcons.people,
                        label: t('View applicants'),
                        run: () => visit('list', r.id),
                    },
                    {
                        icon: actionIcons.edit,
                        label: t('Edit position'),
                        run: () => visit('role', r.id),
                    },
                    r.status === 'Published'
                        ? {
                              icon: actionIcons.close,
                              label: t('Close position'),
                              run: () => publish([r], 'closed'),
                          }
                        : {
                              icon: actionIcons.publish,
                              label: t('Publish on careers page'),
                              disabled: !!r.closing && r.closing < today(),
                              run: () => publish([r], 'open'),
                          },
                    {
                        icon: actionIcons.add,
                        label: t('Record application'),
                        disabled: !openJob(r),
                        run: () => visit('apply', r.id),
                    },
                ]}
                bulk={[
                    {
                        icon: actionIcons.close,
                        label: t('Close to applications'),
                        run: (rows) => publish(rows, 'closed'),
                    },
                ]}
                empty={t(
                    'Create your first job description to start recruiting.',
                )}
            />
            {c.jobs.length > 0 && (
                <>
                    <div className="suite-head">
                        <label>
                            {t('Applicant pipeline')}
                            <select
                                value={roleId ?? ''}
                                onChange={(e) =>
                                    setRole(Number(e.target.value) || null)
                                }
                            >
                                <option value="">{t('All positions')}</option>
                                {c.jobs.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {job && openJob(job) && (
                            <button
                                className="suite-btn"
                                onClick={() => visit('apply', job.id)}
                            >
                                <BriefcaseBusiness size={16} />
                                {t('Record application')}
                            </button>
                        )}
                    </div>
                    {job && (
                        <ol className="hr-flow">
                            {[
                                ...job.stages.map((s) => s.name),
                                'Final review',
                                'Offer',
                                'Hired',
                            ].map((name, i) => (
                                <li key={i}>
                                    <small>{name}</small>
                                    <strong>
                                        {
                                            applications.filter((x) =>
                                                i < job.stages.length + 1
                                                    ? x.stage === i &&
                                                      x.status === 'In review'
                                                    : x.status === name,
                                            ).length
                                        }
                                    </strong>
                                </li>
                            ))}
                        </ol>
                    )}
                    <DataTable
                        title="Applications"
                        heading={<strong>{t('Applications')}</strong>}
                        rows={applications}
                        columns={[
                            {
                                key: 'name',
                                label: 'Applicant',
                                value: (x) => x.name,
                                render: (x) => (
                                    <button
                                        className="hr-link"
                                        onClick={() =>
                                            visit('candidate', x.job, x.id)
                                        }
                                    >
                                        {x.name}
                                    </button>
                                ),
                            },
                            {
                                key: 'job',
                                label: 'Position',
                                value: (x) =>
                                    c.jobs.find((j) => j.id === x.job)?.title ??
                                    '—',
                                filter: true,
                            },
                            {
                                key: 'stage',
                                label: 'Stage',
                                value: (x) => {
                                    const j = c.jobs.find(
                                        (r) => r.id === x.job,
                                    );
                                    return j ? stageName(x, j) : x.status;
                                },
                                filter: true,
                            },
                            {
                                key: 'score',
                                label: 'Mean / 5',
                                value: (x) => x.score,
                                render: (x) => x.score || '—',
                            },
                            {
                                key: 'source',
                                label: 'Source',
                                value: (x) => x.source,
                                filter: true,
                            },
                            {
                                key: 'date',
                                label: 'Received',
                                value: (x) => x.applied,
                            },
                        ]}
                        actions={(x) => [
                            {
                                icon: actionIcons.review,
                                label: t('Review application'),
                                run: () => visit('candidate', x.job, x.id),
                            },
                        ]}
                    />
                </>
            )}
        </>
    );
}

function ReviewCandidate({ c, job, a }: { c: Ctx; job: Job; a: Candidate }) {
    const formatter = useFormat();
    const [error, setError] = useState('');
    const [decision, setDecision] = useState<
        'Offer' | 'Declined' | 'Withdrawn'
    >(a.status === 'Declined' || a.status === 'Withdrawn' ? a.status : 'Offer');
    const [message, setMessage] = useState<string | null>(a.message || null);
    const stage = job.stages[a.stage];
    const standard =
        decision === 'Offer'
            ? 'We would like to offer you the position of ' +
              job.title +
              '. Please review the terms below and let us know your decision.'
            : decision === 'Declined'
              ? 'Thank you for your time and interest in the role of ' +
                job.title +
                '. We have decided to continue with another application. We wish you every success.'
              : 'We confirm we have recorded your withdrawal from consideration for ' +
                job.title +
                '. Thank you for your time.';
    const template =
        'Dear ' +
        a.name +
        ',\n\n' +
        standard +
        '\n\n' +
        c.organization.name +
        ' People team';
    const done = (ok: boolean, msg: string) => setError(ok ? '' : msg);
    return (
        <>
            <section className="suite-card">
                <div className="suite-head">
                    <div>
                        <small>{job.title}</small>
                        <h2>{a.name}</h2>
                        <span className="suite-muted">
                            {a.email} · {a.source} · {a.applied}
                        </span>
                    </div>
                    <span className="suite-pill">{stageName(a, job)}</span>
                </div>
                {a.experience && (
                    <p className="hr-preserve wrap-anywhere">
                        <strong>Relevant experience</strong>
                        <br />
                        {a.experience}
                    </p>
                )}
                {a.portfolio && (
                    <p className="wrap-anywhere">
                        CV or work sample · {a.portfolio}
                    </p>
                )}
                <ol className="hr-flow">
                    {job.stages.map((s, i) => (
                        <li
                            key={s.id}
                            aria-current={
                                a.stage === i && a.status === 'In review'
                                    ? 'step'
                                    : undefined
                            }
                        >
                            <small>{s.name}</small>
                            <strong>
                                {a.assessments[i]
                                    ? 'Completed'
                                    : a.stage === i && a.status === 'In review'
                                      ? 'Current'
                                      : '—'}
                            </strong>
                        </li>
                    ))}
                </ol>
            </section>
            {a.assessments.length > 0 && (
                <section className="suite-card">
                    <h3>Interview record · {a.score} / 5</h3>
                    <p className="suite-muted">
                        Every recorded criterion counts equally. The panel makes
                        the final decision.
                    </p>
                    {a.assessments.map((x) => (
                        <details className="hr-rule" key={x.id}>
                            <summary>
                                {x.stage} · {x.reviewer} · {x.at}
                            </summary>
                            <p>
                                {x.ratings
                                    .map(
                                        (r) =>
                                            r.criterion + ' ' + r.score + '/5',
                                    )
                                    .join(' · ')}
                            </p>
                            <p className="hr-preserve">{x.notes}</p>
                        </details>
                    ))}
                </section>
            )}
            {stage && a.status === 'In review' && (
                <section className="suite-card">
                    <h3>Interview · {stage.name}</h3>
                    <p className="suite-muted">
                        Score against the job criteria using the same scale for
                        everyone. 1 means insufficient evidence, 3 meets
                        expectations and 5 exceeds them.
                    </p>
                    <form
                        className="suite-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const f = new FormData(e.currentTarget);
                            const evidence = field(f, 'evidence').trim();
                            const notes = field(f, 'notes').trim();
                            if (!evidence || !notes)
                                return setError(
                                    'Record evidence and the panel’s comments.',
                                );
                            c.post(
                                '/applications/' + a.id + '/interviews',
                                {
                                    evidence,
                                    notes,
                                    scores: Object.fromEntries(
                                        stage.criteria.map((x) => [
                                            x.id,
                                            Number(f.get('score' + x.id)),
                                        ]),
                                    ),
                                },
                                done,
                            );
                        }}
                    >
                        {stage.criteria.map((criterion) => (
                            <label key={criterion.id}>
                                {criterion.name}
                                <select
                                    name={'score' + criterion.id}
                                    required
                                    defaultValue=""
                                >
                                    <option value="">Select score</option>
                                    {[1, 2, 3, 4, 5].map((n) => (
                                        <option key={n} value={n}>
                                            {n} / 5
                                        </option>
                                    ))}
                                </select>
                            </label>
                        ))}
                        <label className="wide">
                            Evidence or work sample reference
                            <input name="evidence" required />
                        </label>
                        <label className="wide">
                            Panel notes
                            <textarea name="notes" required />
                        </label>
                        <div className="wide">
                            <button className="suite-btn primary">
                                Save interview and advance{' '}
                                <ArrowRight size={14} />
                            </button>
                        </div>
                    </form>
                </section>
            )}
            {error && <p role="alert">{error}</p>}
            {a.status !== 'Hired' && (
                <section className="suite-card">
                    <h3>Decision and correspondence</h3>
                    <p className="suite-muted">
                        Messages are drafts for review. Saving an offer drafts
                        the offer letter in the document studio.
                    </p>
                    <form
                        className="suite-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const f = new FormData(e.currentTarget);
                            const reason = field(f, 'reason').trim();
                            if (!reason || !(message ?? template).trim())
                                return setError('Add a reason and a message.');
                            const offering = decision === 'Offer';
                            if (offering && stage)
                                return setError(
                                    'Complete the interviews before making an offer.',
                                );
                            c.post(
                                '/applications/' + a.id + '/decision',
                                {
                                    outcome: decision.toLowerCase(),
                                    reason,
                                    message: message ?? template,
                                    salary: offering ? f.get('salary') : null,
                                    start: offering ? f.get('start') : null,
                                    terms: offering ? f.get('terms') : null,
                                },
                                done,
                            );
                        }}
                    >
                        <label>
                            Outcome
                            <select
                                value={decision}
                                onChange={(e) => {
                                    setDecision(
                                        e.target.value as typeof decision,
                                    );
                                    setMessage(null);
                                }}
                            >
                                <option disabled={!!stage} value="Offer">
                                    Make an offer
                                </option>
                                <option value="Declined">
                                    Decline application
                                </option>
                                <option value="Withdrawn">Withdrawal</option>
                            </select>
                        </label>
                        <label>
                            Internal reason
                            <input
                                name="reason"
                                disabled={decision === 'Offer' && !!stage}
                                required
                                defaultValue={a.decision}
                            />
                        </label>
                        {decision === 'Offer' && !stage && (
                            <>
                                <label>
                                    Monthly base in FCFA
                                    <input
                                        required
                                        name="salary"
                                        type="number"
                                        min={0}
                                        max={1e10}
                                        defaultValue={a.salary || ''}
                                    />
                                </label>
                                <label>
                                    Proposed start
                                    <input
                                        required
                                        name="start"
                                        type="date"
                                        defaultValue={a.start}
                                    />
                                </label>
                                <label className="wide">
                                    Offer terms
                                    <textarea
                                        required
                                        name="terms"
                                        defaultValue={a.terms}
                                        rows={4}
                                    />
                                </label>
                            </>
                        )}
                        <label className="wide">
                            Candidate email
                            <textarea
                                rows={6}
                                value={message ?? template}
                                disabled={decision === 'Offer' && !!stage}
                                required
                                onChange={(e) => setMessage(e.target.value)}
                            />
                        </label>
                        <div className="wide suite-row">
                            <button
                                className="suite-btn"
                                disabled={decision === 'Offer' && !!stage}
                            >
                                Save decision
                            </button>
                            {stage && decision === 'Offer' && (
                                <span className="suite-muted">
                                    Complete the interviews to issue an offer.
                                </span>
                            )}
                        </div>
                    </form>
                </section>
            )}
            {decision === 'Offer' && a.status === 'Offer' && (
                <section className="suite-card">
                    <h3>Accepted offer</h3>
                    <p>
                        {money(formatter, a.salary, c.organization.currency)}{' '}
                        per month · Starts {a.start}
                    </p>
                    <form
                        className="suite-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const f = new FormData(e.currentTarget);
                            c.post(
                                '/applications/' + a.id + '/hire',
                                {
                                    manager_id: f.get('manager') || null,
                                    owner_id: f.get('owner'),
                                    accepted: f.has('accepted'),
                                },
                                done,
                            );
                        }}
                    >
                        <label>
                            Line manager
                            <select
                                name="manager"
                                required
                                defaultValue={c.staff[0]?.id ?? ''}
                            >
                                {c.staff.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name} · {m.role}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <OwnerPicker c={c} employee={null} />
                        <div className="wide suite-row hr-accept">
                            <label>
                                <input
                                    type="checkbox"
                                    name="accepted"
                                    required
                                />{' '}
                                Candidate acceptance recorded
                            </label>
                            <button className="suite-btn primary">
                                Convert to employee
                            </button>
                            <HelpTip label="What conversion creates">
                                Create a contract and a six-step onboarding
                                plan. The owner coordinates the start and each
                                assignee sees their own tasks. Team sign-in
                                needs a separate invitation.
                            </HelpTip>
                        </div>
                    </form>
                </section>
            )}
            {a.status === 'Hired' && (
                <section className="suite-card">
                    <p>{a.decision}</p>
                    {a.employee && (
                        <button
                            className="suite-btn primary"
                            onClick={() => c.go('people', a.employee ?? '')}
                        >
                            View employee
                        </button>
                    )}
                </section>
            )}
        </>
    );
}
