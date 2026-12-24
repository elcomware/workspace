import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';
import { ChevronLeft, Gauge, TrendingUp, Award } from 'lucide-react';
import { localized, type Localized } from './reviewTemplateTypes';
import './questionnaire-workbench.css';
import './questionnaire-moderation.css';

type Axis = 'performance' | 'development';
type Role = 'self' | 'manager' | 'peer';
type Bands = { key: string; minimum: string }[];
type Thresholds = Partial<Record<Axis, { middle: string; high: string }>>;
type Rubrics = Partial<Record<Role, Record<string, string>>>;
type Detail = {
    id: number;
    label: string;
    template: number;
    axes: Axis[];
    reviews: {
        role: Role;
        submission: number | null;
        evidence: {
            key: string;
            label: Localized;
            na: boolean;
            value: string | Localized[];
            rubric: { key: string; label: Localized }[];
        }[];
    }[];
    frozen: boolean;
    publication: { id: number; version: number; moderation: number } | null;
    policy: {
        id: number;
        version: number;
        definition: { gradeBands: Bands; axisThresholds: Thresholds };
    } | null;
    draft: {
        id: number;
        version: number;
        policy: number;
        axes: Record<Axis, { state: string; score: string | null }>;
        grade: string | null;
        rubrics: Rubrics;
    } | null;
};

const axes = {
    performance: 'Performance',
    development: 'Development',
} as const;
const roles = {
    self: 'Self review',
    manager: 'Manager review',
    peer: 'Peer review',
} as const;
const kinds: Record<string, string> = {
    employee: 'Individual',
    team: 'Team',
    unit: 'Business unit',
    organization: 'Organisation',
};

function usePrivateSave() {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const lock = useRef(false);

    async function save(url: string, body: object) {
        if (lock.current) return;
        lock.current = true;
        setBusy(true);
        setError('');
        try {
            const token = document.cookie
                .split('; ')
                .find((part) => part.startsWith('XSRF-TOKEN='));
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
                },
                body: JSON.stringify(body),
            });
            if (response.status === 422) {
                const data = (await response.json()) as {
                    errors?: Record<string, string[]>;
                };
                setError(
                    Object.values(data.errors ?? {}).flat()[0] ??
                        t('Unable to save. Try again.'),
                );
                return;
            }
            if (!response.ok) throw new Error();
            router.reload();
        } catch {
            setError(t('Unable to save. Try again.'));
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }

    return { save, busy, error };
}

function PolicyEditor({
    detail,
    cycle,
    base,
}: {
    detail: Detail;
    cycle: number;
    base: string;
}) {
    const { t } = useT();
    const f = useFormat();
    const [bands, setBands] = useState<Bands>(
        detail.policy?.definition.gradeBands ?? [],
    );
    const [thresholds, setThresholds] = useState<Thresholds>(
        detail.policy?.definition.axisThresholds ?? {},
    );
    const [reason, setReason] = useState('');
    const saving = usePrivateSave();
    const hasPerformance = detail.axes.includes('performance');
    const submit = (e: FormEvent) => {
        e.preventDefault();
        void saving.save(base + '/policy', {
            cycle,
            template: detail.template,
            previous: detail.policy?.id ?? null,
            bands,
            thresholds,
            reason,
        });
    };
    if (detail.frozen)
        return (
            <Panel title={t('Scoring policy')}>
                <p>{t('Scoring policy locked after moderation.')}</p>
                <dl className="qm-policy-facts">
                    {bands.map((band) => (
                        <div key={band.key}>
                            <dt>{band.key}</dt>
                            <dd>{f.decimal(band.minimum)}</dd>
                        </div>
                    ))}
                    {detail.axes.map((axis) => {
                        const pair = thresholds[axis];
                        return (
                            pair && (
                                <div key={axis}>
                                    <dt>{t(axes[axis])}</dt>
                                    <dd>
                                        {f.decimal(pair.middle)} /{' '}
                                        {f.decimal(pair.high)}
                                    </dd>
                                </div>
                            )
                        );
                    })}
                </dl>
            </Panel>
        );

    return (
        <Panel
            title={t('Scoring policy')}
            actions={
                <HelpTip
                    label={t('Scoring policy')}
                    ariaLabel={t('Scoring policy help')}
                >
                    {t(
                        'Grade bands start at zero. Thresholds are optional. The policy locks after the first moderation.',
                    )}
                </HelpTip>
            }
        >
            <form className="qw-stack qw-form" onSubmit={submit}>
                {hasPerformance && (
                    <fieldset className="qw-question qw-stack">
                        <legend>{t('Performance grade bands')}</legend>
                        {bands.map((band, index) => (
                            <div className="qm-control-row" key={index}>
                                <label>
                                    {t('Grade code')}
                                    <input
                                        value={band.key}
                                        maxLength={32}
                                        onChange={(e) =>
                                            setBands(
                                                bands.map((b, n) =>
                                                    n === index
                                                        ? {
                                                              ...b,
                                                              key: e.target
                                                                  .value,
                                                          }
                                                        : b,
                                                ),
                                            )
                                        }
                                        required
                                    />
                                </label>
                                <label>
                                    {t('From score')}
                                    <input
                                        value={band.minimum}
                                        inputMode="decimal"
                                        maxLength={10}
                                        onChange={(e) =>
                                            setBands(
                                                bands.map((b, n) =>
                                                    n === index
                                                        ? {
                                                              ...b,
                                                              minimum:
                                                                  e.target.value.replace(
                                                                      ',',
                                                                      '.',
                                                                  ),
                                                          }
                                                        : b,
                                                ),
                                            )
                                        }
                                        required
                                    />
                                </label>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() =>
                                        setBands(
                                            bands.filter((_, n) => n !== index),
                                        )
                                    }
                                >
                                    {t('Remove')}
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={bands.length >= 20}
                            onClick={() =>
                                setBands([
                                    ...bands,
                                    {
                                        key: '',
                                        minimum: bands.length === 0 ? '0' : '',
                                    },
                                ])
                            }
                        >
                            {t('Add grade band')}
                        </Button>
                    </fieldset>
                )}
                {detail.axes.map((axis) => (
                    <fieldset className="qw-question qw-stack" key={axis}>
                        <legend>{t(axes[axis])}</legend>
                        {thresholds[axis] ? (
                            <>
                                <div className="qm-control-row">
                                    <label>
                                        {t('Middle threshold')}
                                        <input
                                            value={thresholds[axis]?.middle}
                                            inputMode="decimal"
                                            maxLength={10}
                                            required
                                            onChange={(e) =>
                                                setThresholds({
                                                    ...thresholds,
                                                    [axis]: {
                                                        ...thresholds[axis],
                                                        middle: e.target.value.replace(
                                                            ',',
                                                            '.',
                                                        ),
                                                    } as {
                                                        middle: string;
                                                        high: string;
                                                    },
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('High threshold')}
                                        <input
                                            value={thresholds[axis]?.high}
                                            inputMode="decimal"
                                            maxLength={10}
                                            required
                                            onChange={(e) =>
                                                setThresholds({
                                                    ...thresholds,
                                                    [axis]: {
                                                        ...thresholds[axis],
                                                        high: e.target.value.replace(
                                                            ',',
                                                            '.',
                                                        ),
                                                    } as {
                                                        middle: string;
                                                        high: string;
                                                    },
                                                })
                                            }
                                        />
                                    </label>
                                </div>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => {
                                        const next = { ...thresholds };
                                        delete next[axis];
                                        setThresholds(next);
                                    }}
                                >
                                    {t('Remove thresholds')}
                                </Button>
                            </>
                        ) : (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() =>
                                    setThresholds({
                                        ...thresholds,
                                        [axis]: { middle: '', high: '' },
                                    })
                                }
                            >
                                {t('Set thresholds')}
                            </Button>
                        )}
                    </fieldset>
                ))}
                <label>
                    {t('Reason')}
                    <input
                        value={reason}
                        maxLength={500}
                        required
                        onChange={(e) => setReason(e.target.value)}
                    />
                </label>
                {saving.error && <p role="alert">{saving.error}</p>}
                <Button type="submit" variant="primary" disabled={saving.busy}>
                    {t('Save scoring policy')}
                </Button>
            </form>
        </Panel>
    );
}

function Evidence({ detail, base }: { detail: Detail; base: string }) {
    const { t, locale } = useT();
    const f = useFormat();
    const [rubrics, setRubrics] = useState<Rubrics>(
        detail.draft?.rubrics ?? {},
    );
    const [reason, setReason] = useState('');
    const saving = usePrivateSave();
    const allSubmitted =
        detail.reviews.length > 0 &&
        detail.reviews.every((r) => r.submission !== null);
    const allRubrics = detail.reviews.every((r) =>
        r.evidence.every(
            (q) => q.rubric.length === 0 || !!rubrics[r.role]?.[q.key],
        ),
    );

    return (
        <Panel
            title={detail.label}
            actions={
                <HelpTip
                    label={t('Moderation')}
                    ariaLabel={t('Moderation help')}
                >
                    {t(
                        'Choose rubric levels based on the submitted evidence. A saved moderation is not a released result.',
                    )}
                </HelpTip>
            }
        >
            {detail.draft && (
                <div className="qm-draft">
                    <strong>{t('Unreleased score preview')}</strong>
                    <dl className="qm-score-grid">
                        {detail.axes.map((axis) => {
                            const score = detail.draft?.axes[axis].score;
                            return (
                                <div key={axis} data-axis={axis}>
                                    <dt>
                                        {axis === 'performance' ? (
                                            <Gauge size={16} aria-hidden />
                                        ) : (
                                            <TrendingUp size={16} aria-hidden />
                                        )}
                                        {t(axes[axis])}
                                    </dt>
                                    <dd
                                        title={
                                            score == null
                                                ? undefined
                                                : f.decimal(score)
                                        }
                                    >
                                        {score == null
                                            ? t('Not scored')
                                            : f.number(Number(score), 2)}
                                    </dd>
                                </div>
                            );
                        })}
                        {detail.draft.grade && (
                            <div data-axis="grade">
                                <dt>
                                    <Award size={16} aria-hidden />
                                    {t('Grade code')}
                                </dt>
                                <dd>{detail.draft.grade}</dd>
                            </div>
                        )}
                    </dl>
                </div>
            )}
            <form
                className="qw-form qw-stack"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!detail.policy || !allSubmitted || !allRubrics) return;
                    void saving.save(base + '/record', {
                        target: detail.id,
                        policy: detail.draft?.policy ?? detail.policy.id,
                        previous: detail.draft?.id ?? null,
                        submissions: Object.fromEntries(
                            detail.reviews.map((r) => [r.role, r.submission]),
                        ),
                        rubrics,
                        reason,
                    });
                }}
            >
                {detail.reviews.map((r) => (
                    <fieldset key={r.role} className="qw-question qw-stack">
                        <legend>{t(roles[r.role])}</legend>
                        {r.submission === null ? (
                            <p>{t('Awaiting submission')}</p>
                        ) : (
                            r.evidence.map((q) => {
                                const label = localized(q.label, locale);
                                return (
                                    <div key={q.key} className="qw-stack">
                                        <strong>{label}</strong>
                                        <p className="qm-answer">
                                            {q.na && (
                                                <b>{t('Not applicable')}: </b>
                                            )}
                                            {typeof q.value === 'string'
                                                ? q.value
                                                : q.value
                                                      .map((v) =>
                                                          localized(v, locale),
                                                      )
                                                      .join(', ')}
                                        </p>
                                        {q.rubric.length > 0 && (
                                            <Combobox
                                                label={t(
                                                    'Rubric level for :question',
                                                    { question: label },
                                                )}
                                                value={
                                                    rubrics[r.role]?.[q.key] ??
                                                    ''
                                                }
                                                options={q.rubric.map(
                                                    (level) => ({
                                                        value: level.key,
                                                        label: localized(
                                                            level.label,
                                                            locale,
                                                        ),
                                                    }),
                                                )}
                                                onChange={(value) =>
                                                    setRubrics({
                                                        ...rubrics,
                                                        [r.role]: {
                                                            ...rubrics[r.role],
                                                            [q.key]:
                                                                String(value),
                                                        },
                                                    })
                                                }
                                            />
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </fieldset>
                ))}
                {!detail.policy && <p>{t('Set a scoring policy first.')}</p>}
                {detail.policy && allSubmitted && (
                    <>
                        <label>
                            {t('Moderation reason')}
                            <textarea
                                required
                                maxLength={500}
                                rows={2}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </label>
                        {saving.error && <p role="alert">{saving.error}</p>}
                        <Button
                            type="submit"
                            variant="primary"
                            disabled={saving.busy || !allRubrics}
                        >
                            {t(
                                detail.draft
                                    ? 'Save moderation correction'
                                    : 'Save moderation draft',
                            )}
                        </Button>
                    </>
                )}
            </form>
        </Panel>
    );
}

type Props = {
    organization: { slug: string };
    cycle: { id: number; name: string };
    targets: { id: number; label: string; kind: string }[];
    after: number | null;
    next: number | null;
    detail: Detail | null;
};

export default function QuestionnaireModeration({
    organization,
    cycle,
    targets,
    after,
    next,
    detail,
}: Props) {
    const { t } = useT();
    const manage =
        '/work/' + organization.slug + '/performance/questionnaires/manage';
    const base = manage + '/moderation';
    const href = base + '?cycle=' + cycle.id;

    return (
        <div className="qw-stack qm-workbench">
            <Head title={t('Moderate questionnaires')} />
            <Link
                href={manage + '?cycle=' + cycle.id}
                className="v-button v-secondary v-size-sm qm-back"
            >
                <ChevronLeft size={15} aria-hidden />
                {t('Back to questionnaire management')}
            </Link>
            <header>
                <h1>{t('Moderate questionnaires')}</h1>
                <p>{cycle.name}</p>
            </header>
            <div className="qm-grid">
                <div className="qw-stack">
                    <Panel title={t('Review subjects')}>
                        {targets.length === 0 ? (
                            <p>
                                {t(
                                    'No questionnaires launched for this cycle.',
                                )}
                            </p>
                        ) : (
                            <ul className="qm-targets">
                                {targets.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={href + '&target=' + row.id}
                                            aria-current={
                                                row.id === detail?.id
                                                    ? 'page'
                                                    : undefined
                                            }
                                        >
                                            {row.label}
                                            <small>
                                                {t(
                                                    kinds[row.kind] ??
                                                        'Review subject',
                                                )}
                                            </small>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {after !== null && (
                            <Link className="qw-link" href={href}>
                                {t('First page')}
                            </Link>
                        )}
                        {next !== null && (
                            <Link
                                className="op-link"
                                href={href + '&after=' + next}
                            >
                                {t('Next')}
                            </Link>
                        )}
                    </Panel>
                    {detail && (
                        <PolicyEditor
                            key={
                                detail.template +
                                ':' +
                                (detail.policy?.id ?? 0) +
                                ':' +
                                detail.frozen
                            }
                            detail={detail}
                            cycle={cycle.id}
                            base={base}
                        />
                    )}
                </div>
                {detail ? (
                    <div className="qw-stack">
                        <Evidence
                            key={detail.id + ':' + (detail.draft?.id ?? 0)}
                            detail={detail}
                            base={base}
                        />
                        <PublicationPanel
                            key={
                                detail.id +
                                ':' +
                                (detail.draft?.id ?? 0) +
                                ':' +
                                (detail.publication?.id ?? 0)
                            }
                            detail={detail}
                            base={base}
                        />
                    </div>
                ) : (
                    <Panel title={t('Submitted evidence')}>
                        <p>{t('Choose a review subject.')}</p>
                    </Panel>
                )}
            </div>
        </div>
    );
}

function PublicationPanel({ detail, base }: { detail: Detail; base: string }) {
    const { t } = useT();
    const f = useFormat();
    const [confirmed, setConfirmed] = useState(false);
    const [reason, setReason] = useState('');
    const saving = usePrivateSave();
    const draft = detail.draft;
    const latest = detail.publication;
    const waiting = draft !== null && draft.id !== latest?.moderation;
    const resultPath =
        base.replace(/\/manage\/moderation$/, '/results/') + detail.id;

    return (
        <Panel
            title={t('Result publication')}
            actions={
                <HelpTip
                    label={t('Result publication')}
                    ariaLabel={t('Result publication help')}
                >
                    {t(
                        'Publishing shares this reviewed version only with authorized people. It does not change employment or pay.',
                    )}
                </HelpTip>
            }
        >
            {latest === null ? (
                <p>{t('No result published yet.')}</p>
            ) : (
                <div className="qw-stack">
                    <p>
                        {t('Published version :version', {
                            version: f.number(latest.version),
                        })}
                    </p>
                    <Link href={resultPath} className="qw-link">
                        {t('View published result')}
                    </Link>
                </div>
            )}
            {waiting && draft && (
                <form
                    className="qw-form qw-stack"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!confirmed || saving.busy) return;
                        void saving.save(base + '/publish', {
                            target: detail.id,
                            moderation: draft.id,
                            previous: latest?.id ?? null,
                            confirmed,
                            reason,
                        });
                    }}
                >
                    <p>
                        {t('Reviewed version :version', {
                            version: f.number(draft.version),
                        })}
                    </p>
                    <label>
                        {t('Publication reason')}
                        <textarea
                            required
                            maxLength={500}
                            rows={2}
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                        />
                    </label>
                    <label className="qm-checkbox">
                        <input
                            type="checkbox"
                            required
                            checked={confirmed}
                            onChange={(event) =>
                                setConfirmed(event.target.checked)
                            }
                        />
                        {t('I approve this reviewed version for publication.')}
                    </label>
                    {saving.error && <p role="alert">{saving.error}</p>}
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={saving.busy || !confirmed}
                    >
                        {t(
                            latest
                                ? 'Publish corrected result'
                                : 'Publish reviewed result',
                        )}
                    </Button>
                </form>
            )}
        </Panel>
    );
}
