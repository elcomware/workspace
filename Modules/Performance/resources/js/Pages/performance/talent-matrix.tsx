import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, LayoutGrid } from 'lucide-react';
import { useState } from 'react';
import './questionnaire-workbench.css';
import './questionnaire-moderation.css';
import './talent-matrix.css';

type Scope = 'organization' | 'unit' | 'team';
type Band = 'low' | 'middle' | 'high';
type Pair = { middle: string; high: string } | null;
type Group = {
    policy: number;
    policyVersion: number;
    classified: number;
    unclassified: number;
    cells: Record<Band, Record<Band, number>>;
    thresholds: { performance: Pair; development: Pair };
};
type Launch = {
    id: number;
    cycleId: number;
    cycleName: string;
    scope: Scope;
    confirmedAsOf: string;
    launchedAt: string;
};
type Matrix = {
    cycle: { id: number; name: string };
    cohort: {
        id: number;
        scope: Scope;
        confirmedAsOf: string;
        launchedAt: string;
        includeDescendants: boolean;
    };
    observedAt: string;
    counts: {
        targets: number;
        released: number;
        unreleased: number;
        classified: number;
        unclassified: number;
        unboundPolicy: number;
        policies: Group[];
    };
};
type Props = {
    organization: { slug: string };
    launches: Launch[];
    before: number | null;
    next: number | null;
    selection: { cycleId: number; launchId: number } | null;
    matrix: Matrix | null;
    issue: string | null;
};

const bands = ['low', 'middle', 'high'] as const;
const bandLabels = {
    low: 'Low band',
    middle: 'Middle band',
    high: 'High band',
} as const;
const scopes = {
    organization: 'Organisation',
    unit: 'Business unit',
    team: 'Team',
} as const;

function CohortSummary({ matrix }: { matrix: Matrix }) {
    const { t } = useT();
    const f = useFormat();
    const c = matrix.counts;
    return (
        <Panel
            title={t('Cohort summary')}
            actions={
                <HelpTip label={t('Cohort summary')}>
                    {t(
                        'Only individual reviews in this confirmed launch are counted. Unclassified results are published but lack a valid placement; awaiting publication is not a low score.',
                    )}
                </HelpTip>
            }
        >
            <dl className="qm-score-grid tm-metrics">
                <div>
                    <dt>{t('People in cohort')}</dt>
                    <dd>{f.number(c.targets)}</dd>
                </div>
                <div>
                    <dt>{t('Published results')}</dt>
                    <dd>{f.number(c.released)}</dd>
                </div>
                <div>
                    <dt>{t('Placed in matrix')}</dt>
                    <dd>{f.number(c.classified)}</dd>
                </div>
                <div>
                    <dt>{t('Awaiting publication')}</dt>
                    <dd>{f.number(c.unreleased)}</dd>
                </div>
                <div>
                    <dt>{t('Not classified')}</dt>
                    <dd>{f.number(c.unclassified)}</dd>
                </div>
            </dl>
            {c.unboundPolicy > 0 && (
                <p className="tm-quiet">
                    {t(
                        'Of unclassified results, :count have no bound policy.',
                        { count: f.number(c.unboundPolicy) },
                    )}
                </p>
            )}
        </Panel>
    );
}

function MatrixView({ matrix }: { matrix: Matrix }) {
    const { t } = useT();
    const f = useFormat();
    const groups = matrix.counts.policies;
    const [picked, setPicked] = useState(groups[0]?.policy ?? 0);
    const group =
        groups.find((row) => row.policy === picked) ?? groups[0] ?? null;
    const policyLabel = (row: Group) =>
        t('Policy :reference · version :version', {
            reference: f.number(row.policy),
            version: f.number(row.policyVersion),
        });
    const decimal = (value: string) =>
        f.decimal(
            value.includes('.')
                ? value.replace(/0+$/, '').replace(/\.$/, '')
                : value,
        );
    const thresholdLabel = (pair: Pair) =>
        pair === null
            ? t('Not set')
            : t('Middle ≥ :middle · High ≥ :high', {
                  middle: decimal(pair.middle),
                  high: decimal(pair.high),
              });

    return (
        <Panel
            title={t('Development matrix')}
            description={matrix.cycle.name}
            actions={
                <HelpTip label={t('Development matrix')}>
                    {t(
                        'The latest published result determines each placement under its own scoring policy. Different policies are never pooled. Counts do not determine employment, promotion or pay.',
                    )}
                </HelpTip>
            }
        >
            <div className="qw-stack tm-detail">
                <div className="tm-context">
                    <strong>{t(scopes[matrix.cohort.scope])}</strong>
                    <span>
                        {t('Launch :reference', {
                            reference: f.number(matrix.cohort.id),
                        })}
                    </span>
                    <span>
                        {t('Confirmed on :date', {
                            date: f.date(matrix.cohort.confirmedAsOf),
                        })}
                    </span>
                    {matrix.cohort.includeDescendants && (
                        <span>{t('Includes sub-units')}</span>
                    )}
                    <span>
                        {t('Observed on')} {f.dateTime(matrix.observedAt)}
                    </span>
                </div>
                {matrix.counts.targets === 0 ? (
                    <p>{t('This launch contains no individual reviews.')}</p>
                ) : group === null ? (
                    <p>
                        {t(
                            'No published results with a bound scoring policy yet.',
                        )}
                    </p>
                ) : (
                    <>
                        {groups.length > 1 ? (
                            <div className="qw-field tm-policy-picker">
                                <span className="qw-label">
                                    {t('Scoring policy')}
                                </span>
                                <Combobox
                                    label={t('Scoring policy')}
                                    value={group.policy}
                                    options={groups.map((row) => ({
                                        value: row.policy,
                                        label: policyLabel(row),
                                    }))}
                                    onChange={(value) =>
                                        setPicked(Number(value))
                                    }
                                />
                            </div>
                        ) : (
                            <strong>{policyLabel(group)}</strong>
                        )}
                        <dl className="qm-policy-facts tm-thresholds">
                            <div>
                                <dt>{t('Performance thresholds')}</dt>
                                <dd>
                                    {thresholdLabel(
                                        group.thresholds.performance,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Development thresholds')}</dt>
                                <dd>
                                    {thresholdLabel(
                                        group.thresholds.development,
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <p className="tm-quiet">
                            {t(
                                ':placed placed · :unclassified not classified',
                                {
                                    placed: f.number(group.classified),
                                    unclassified: f.number(group.unclassified),
                                },
                            )}
                        </p>
                        {group.classified === 0 ? (
                            <p>
                                {t(
                                    'No results can be placed under this policy yet.',
                                )}
                            </p>
                        ) : (
                            <div className="qm-nine-box tm-matrix">
                                <table
                                    aria-label={t('Development matrix counts')}
                                >
                                    <caption>
                                        {t('Performance')} → ·{' '}
                                        {t('Development')} ↑
                                    </caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                <span aria-hidden="true">
                                                    ↗
                                                </span>
                                            </th>
                                            {bands.map((p) => (
                                                <th key={p} scope="col">
                                                    {t(bandLabels[p])}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[...bands].reverse().map((d) => (
                                            <tr key={d}>
                                                <th scope="row">
                                                    {t(bandLabels[d])}
                                                </th>
                                                {bands.map((p) => (
                                                    <td
                                                        key={p}
                                                        data-populated={
                                                            group.cells[d][p] >
                                                            0
                                                        }
                                                    >
                                                        {f.number(
                                                            group.cells[d][p],
                                                        )}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </>
                )}
            </div>
        </Panel>
    );
}

export default function TalentMatrixPage({
    organization,
    launches,
    before,
    next,
    selection,
    matrix,
    issue,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const manage =
        '/work/' + organization.slug + '/performance/questionnaires/manage';
    const base = manage + '/development-matrix';
    const href = (row: Launch) =>
        base +
        '?cycle=' +
        row.cycleId +
        '&launch=' +
        row.id +
        (before === null ? '' : '&before=' + before);
    const pageHref = (cursor: number | null) => {
        const params = new URLSearchParams();
        if (selection) {
            params.set('cycle', String(selection.cycleId));
            params.set('launch', String(selection.launchId));
        }
        if (cursor !== null) params.set('before', String(cursor));
        const query = params.toString();
        return base + (query === '' ? '' : '?' + query);
    };
    return (
        <div
            className="qw-stack qm-workbench tm-workbench"
            data-workspace="people"
        >
            <Head title={t('Development matrix')} />
            <header className="tm-head">
                <div className="qw-head">
                    <span className="v-icon-tile">
                        <LayoutGrid size={22} aria-hidden="true" />
                    </span>
                    <h1>{t('Development matrix')}</h1>
                </div>
                <Link
                    href={
                        manage +
                        (selection ? '?cycle=' + selection.cycleId : '')
                    }
                    className="v-button v-secondary v-size-sm"
                >
                    <ChevronLeft size={15} aria-hidden="true" />
                    {t('Back to questionnaire management')}
                </Link>
            </header>
            <div className="qm-grid">
                <div className="qw-stack">
                    {matrix && <CohortSummary matrix={matrix} />}
                    <Panel
                        title={t('Confirmed review cohorts')}
                        actions={
                            <HelpTip label={t('Confirmed review cohorts')}>
                                {t(
                                    'Each item is one exact confirmed launch. Earlier team membership is not inferred from the organisation today.',
                                )}
                            </HelpTip>
                        }
                    >
                        {launches.length === 0 ? (
                            <p>
                                {t(
                                    before === null
                                        ? 'No group review cohorts have launched yet.'
                                        : 'No older review cohorts.',
                                )}
                            </p>
                        ) : (
                            <ul className="qm-targets">
                                {launches.map((row) => (
                                    <li key={row.id}>
                                        <Link
                                            href={href(row)}
                                            aria-current={
                                                selection?.launchId === row.id
                                                    ? 'page'
                                                    : undefined
                                            }
                                        >
                                            <strong>{row.cycleName}</strong>
                                            <small>
                                                {t(scopes[row.scope])} ·{' '}
                                                {t('Launch :reference', {
                                                    reference: f.number(row.id),
                                                })}
                                            </small>
                                            <small>
                                                {t('Confirmed on :date', {
                                                    date: f.date(
                                                        row.confirmedAsOf,
                                                    ),
                                                })}{' '}
                                                ·{' '}
                                                {t('Launched on :date', {
                                                    date: f.dateTime(
                                                        row.launchedAt,
                                                    ),
                                                })}
                                            </small>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="tm-pager">
                            {before !== null && (
                                <Link className="qw-link" href={pageHref(null)}>
                                    {t('First page')}
                                </Link>
                            )}
                            {next !== null && (
                                <Link className="qw-link" href={pageHref(next)}>
                                    {t('Older cohorts')}
                                </Link>
                            )}
                        </div>
                    </Panel>
                </div>
                {matrix ? (
                    <MatrixView key={matrix.cohort.id} matrix={matrix} />
                ) : (
                    <Panel title={t('Published placements')}>
                        <p role={issue ? 'alert' : undefined}>
                            {issue ??
                                t(
                                    'Choose a confirmed review cohort to see its published placements.',
                                )}
                        </p>
                    </Panel>
                )}
            </div>
        </div>
    );
}
