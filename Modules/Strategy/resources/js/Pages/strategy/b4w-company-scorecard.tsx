import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { Segmented } from '@/components/design-system/charts';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    CircleAlert,
    Gauge,
    GitBranch,
    Target,
    UsersRound,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { B4wAttainmentEditor } from '../../Components/strategy/B4wAttainmentEditor';
import {
    B4wPublicationMovement,
    type Movement,
} from '../../Components/strategy/B4wPublicationMovement';
import '@Modules/Strategy/resources/css/strategy.css';

const pillars = ['people', 'process', 'purpose'] as const;
type Pillar = (typeof pillars)[number];
type Lens = 'domains' | 'functions';
type Metric = {
    label: string | null;
    unit: string | null;
    baseline: string | null;
    target: string | null;
    weight: string | null;
    actual: string | null;
    score: string | null;
};
type Element = {
    label: { en: string; fr: string };
    score: string | null;
    known: number;
    configured: number;
    weight: string | null;
    metrics: Metric[];
};
type Attribution = {
    configured: string;
    known: string;
    knownPoints: string;
    points: string | null;
};
type FivePoint = {
    method: string;
    thresholds: string[];
    score: string | null;
    attainmentLevel: number | null;
    pillars: Record<Pillar, { score: string | null; level: number | null }>;
    limitingPillars: Pillar[];
};
type Assessment = {
    fivePoint: FivePoint | null;
    revision: number;
    period: { start: string; end: string; asOf: string };
    score: string | null;
    pillars: Record<Pillar, { score: string | null; elements: Element[] }>;
    lenses: Record<Lens, Record<string, Record<Pillar, Attribution>>>;
    gaps: Record<
        'unknown' | 'unavailable' | 'scope_changed' | 'duplicate_provenance',
        number
    >;
    coverage: {
        known: number;
        configured: number;
        selectedAnchors: number;
        availableAnchors: number;
        complete: boolean;
    };
};
type PublicationChoice = { id: number; year: number; revision: number };
type PublishedYear = PublicationChoice & {
    score: string | null;
    scale: 5 | 100;
    pillars: Record<Pillar, string | null>;
    known: number | null;
    configured: number | null;
};
type AnnualComparison = {
    state: 'unverified';
    current: PublishedYear;
    prior: PublishedYear;
};
type Props = {
    organization: { slug: string };
    plan: { id: number; name: string };
    mode: 'published' | 'preview';
    publication: { id: number; revision: number } | null;
    year: number;
    years: number[];
    history: { id: number; revision: number }[];
    assessment: Assessment | null;
    movement: Movement | null;
    priorYears: PublicationChoice[];
    annualComparison: AnnualComparison | null;
    currentRule: { id: number; revision: number } | null;
    canReview: boolean;
    canEditRules: boolean;
};
const pillarMeta = {
    people: { label: 'B4W People', icon: UsersRound },
    process: { label: 'Process', icon: GitBranch },
    purpose: { label: 'Purpose', icon: Target },
};
const groups = {
    strategic: 'Strategic domain',
    business: 'Business domain',
    operations: 'Operations',
    governance: 'Governance',
    direction: 'Direction',
    management: 'Management',
} as const;
type Review = {
    assessment: Assessment;
    token: string;
    previousRevision: number | null;
};

export default function B4wCompanyScorecard(props: Props) {
    return (
        <B4wCompanyScorecardScreen
            key={[
                props.organization.slug,
                props.plan.id,
                props.year,
                props.mode,
                props.publication?.id,
                props.currentRule?.id,
            ].join(':')}
            {...props}
        />
    );
}

function B4wCompanyScorecardScreen({
    organization,
    plan,
    mode,
    publication,
    year,
    years,
    history,
    assessment: pageAssessment,
    movement,
    priorYears,
    annualComparison,
    currentRule,
    canReview,
    canEditRules,
}: Props) {
    const { t } = useT();
    const fmt = useFormat();
    const [lens, setLens] = useState<Lens>('domains');
    const [review, setReview] = useState<Review | null>(null);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [reviewError, setReviewError] = useState('');
    const lock = useRef(false);
    const errorRef = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (reviewError) errorRef.current?.focus();
    }, [reviewError]);
    const assessment = review?.assessment ?? pageAssessment;
    const base = '/work/' + encodeURIComponent(organization.slug) + '/strategy';
    const view = base + '/b4w/company/' + plan.id;
    const url = (params: Record<string, string>) =>
        view +
        '?' +
        new URLSearchParams({ year: String(year), ...params }).toString();
    async function requestReview(event?: FormEvent) {
        event?.preventDefault();
        if (lock.current || (!review && !canReview)) return;
        lock.current = true;
        setBusy(true);
        setReviewError('');
        const issuing = review !== null;
        try {
            const cookie = document.cookie
                .split('; ')
                .find((part) => part.startsWith('XSRF-TOKEN='));
            const response = await fetch(
                view + (issuing ? '/publications' : '/review'),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(
                            cookie?.slice(11) ?? '',
                        ),
                    },
                    body: JSON.stringify(
                        review ? { token: review.token, reason } : { year },
                    ),
                },
            );
            if (response.status === 422) {
                const data = (await response.json()) as {
                    errors?: Record<string, string[]>;
                };
                setReviewError(
                    Object.values(data.errors ?? {}).flat()[0] ??
                        t(
                            'This review expired or changed. Review the scorecard again.',
                        ),
                );
                if (issuing) {
                    setReview(null);
                    setReason('');
                }
                return;
            }
            if (issuing) {
                if (response.status !== 201) throw new Error();
                const result = (await response.json()) as { id: number };
                setReview(null);
                setReason('');
                router.visit(url({ publication: String(result.id) }));
            } else {
                if (!response.ok) throw new Error();
                setReview((await response.json()) as Review);
            }
        } catch {
            setReview(null);
            setReason('');
            setReviewError(
                issuing
                    ? t('Check publication history before trying again.')
                    : t('Unable to prepare the review. Try again.'),
            );
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }
    const number = (value: string | null) =>
        value === null ? '—' : fmt.decimal(value);
    const scaled = (value: string | null, max: number) =>
        value === null ? '—' : number(value) + ' / ' + max;
    const five = assessment?.fivePoint ?? null;
    const weight = (value: string | null) =>
        value === null
            ? '—'
            : fmt.decimal(
                  value.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''),
              );
    const count = (known: number, configured: number) =>
        t(':known of :total recorded', { known, total: configured });
    const tableTitle =
        lens === 'domains'
            ? t('Domain attribution')
            : t('Function attribution');
    const french = fmt.locale.toLowerCase().startsWith('fr');
    const displayLabel = (labels: Element['label']) =>
        french ? labels.fr : labels.en;
    const low =
        assessment === null
            ? []
            : pillars
                  .flatMap((pillar) =>
                      assessment.pillars[pillar].elements
                          .filter(
                              (element) =>
                                  element.score !== null &&
                                  Number(element.score) < 100,
                          )
                          .map((element) => ({ pillar, element })),
                  )
                  .sort(
                      (a, b) =>
                          Number(a.element.score) - Number(b.element.score),
                  )
                  .slice(0, 3);
    return (
        <div className="dir-root dir-stack b4w-company">
            <Head title={t('B4W company scorecard')} />
            <div className="dir-row-actions">
                <Link
                    className="v-button v-secondary v-size-sm"
                    href={base + '?plan=' + plan.id + '&year=' + year}
                >
                    <ChevronLeft size={15} aria-hidden />
                    {t('Direction')}
                </Link>
                <Combobox
                    label={t('Reporting year')}
                    options={(years.includes(year)
                        ? years
                        : [year, ...years]
                    ).map((y) => ({
                        value: y,
                        label: String(y),
                    }))}
                    value={year}
                    onChange={(value) => router.get(view, { year: value })}
                />
            </div>
            <Panel
                title={t('B4W company scorecard')}
                description={plan.name + ' · ' + year}
                actions={
                    <div className="dir-row-actions">
                        {canEditRules && !review && (
                            <Link
                                className="v-button v-secondary v-size-sm"
                                href={view + '/rules?year=' + year}
                            >
                                {t(
                                    currentRule
                                        ? 'Edit measurement rules'
                                        : 'Set up rules',
                                )}
                            </Link>
                        )}
                        {history.length > 0 && (
                            <Link
                                className="v-button v-secondary v-size-sm"
                                href={url({})}
                                aria-current={
                                    mode === 'published' ? 'page' : undefined
                                }
                            >
                                {t('Published results')}
                            </Link>
                        )}
                        <Link
                            className="v-button v-secondary v-size-sm"
                            href={url({ preview: '1' })}
                            aria-current={
                                mode === 'preview' ? 'page' : undefined
                            }
                        >
                            {t('Current preview')}
                        </Link>
                    </div>
                }
            >
                <p className="dir-muted">
                    {publication
                        ? t('Publication :number', {
                              number: publication.revision,
                          })
                        : t('Company draft for selected annual plans')}
                </p>
                {review && (
                    <p role="status">
                        {t(
                            'Review snapshot ready. Check the refreshed results below before confirming publication.',
                        )}
                    </p>
                )}
                {canReview && !review && (
                    <div className="dir-row-actions">
                        <Button
                            size="sm"
                            variant="primary"
                            loading={busy}
                            onClick={() => void requestReview()}
                        >
                            {history.length > 0
                                ? t('Review correction')
                                : t('Review to issue')}
                        </Button>
                        <HelpTip label={t('Review to issue')}>
                            {t(
                                'The prepared review expires after ten minutes. Any change to the evidence requires a new review.',
                            )}
                        </HelpTip>
                    </div>
                )}
                {reviewError && (
                    <p role="alert" tabIndex={-1} ref={errorRef}>
                        {reviewError}
                    </p>
                )}
                {assessment && (
                    <p className="dir-muted">
                        {fmt.date(assessment.period.start)} –{' '}
                        {fmt.date(assessment.period.end)} ·{' '}
                        {t('Evidence as of :date', {
                            date: fmt.date(assessment.period.asOf),
                        })}
                    </p>
                )}
            </Panel>
            {currentRule !== null && !review && (
                <B4wAttainmentEditor
                    key={currentRule.id}
                    url={view}
                    year={year}
                    version={currentRule.id}
                    thresholds={five?.thresholds ?? null}
                />
            )}
            {assessment === null ? (
                <Panel title={t('No B4W rules for this year')}>
                    <p>{t('Choose a year with recorded scorecard rules.')}</p>
                </Panel>
            ) : (
                <>
                    <div className="b4w-top">
                        <section
                            className="b4w-metrics"
                            aria-label={t('Score summary')}
                        >
                            <div
                                className="dir-well b4w-metric"
                                data-pillar="b4w"
                            >
                                <span className="b4w-metric-title">
                                    <Gauge size={17} aria-hidden />
                                    {t('B4W score')}
                                </span>
                                <strong>
                                    {scaled(
                                        five ? five.score : assessment.score,
                                        five ? 5 : 100,
                                    )}
                                </strong>
                                <HelpTip
                                    label={t('How the B4W score is calculated')}
                                >
                                    {t(
                                        'Cube root of People × Process × Purpose. All three scores are required.',
                                    )}
                                </HelpTip>
                            </div>
                            {pillars.map((pillar) => {
                                const { label, icon: Icon } =
                                    pillarMeta[pillar];
                                return (
                                    <div
                                        key={pillar}
                                        className="dir-well b4w-metric"
                                        data-pillar={pillar}
                                    >
                                        <span className="b4w-metric-title">
                                            <Icon size={17} aria-hidden />
                                            {t(label)}
                                        </span>
                                        <strong>
                                            {scaled(
                                                five
                                                    ? five.pillars[pillar].score
                                                    : assessment.pillars[pillar]
                                                          .score,
                                                five ? 5 : 100,
                                            )}
                                        </strong>
                                        {five?.pillars[pillar].level !=
                                            null && (
                                            <small>
                                                {t(
                                                    'Attainment level :level of 5',
                                                    {
                                                        level: five.pillars[
                                                            pillar
                                                        ].level,
                                                    },
                                                )}
                                            </small>
                                        )}
                                    </div>
                                );
                            })}
                        </section>
                        <Panel
                            title={t('Coverage and lowest measured results')}
                            actions={<CircleAlert size={17} aria-hidden />}
                        >
                            {five ? (
                                <div className="dir-well dir-stack">
                                    <div className="dir-row-actions">
                                        <strong>
                                            {five.attainmentLevel === null
                                                ? t('Attainment incomplete')
                                                : t(
                                                      'Attainment level :level of 5',
                                                      {
                                                          level: five.attainmentLevel,
                                                      },
                                                  )}
                                        </strong>
                                        <HelpTip label={t('Attainment level')}>
                                            {t(
                                                'The level is capped by the weakest pillar and uses unrounded values. The score measures overall achievement.',
                                            )}
                                        </HelpTip>
                                    </div>
                                    {five.limitingPillars.length > 0 && (
                                        <p>
                                            {t('Limiting pillars')}:{' '}
                                            {five.limitingPillars
                                                .map((pillar) =>
                                                    t(pillarMeta[pillar].label),
                                                )
                                                .join(', ')}
                                        </p>
                                    )}
                                    <details className="b4w-detail">
                                        <summary>
                                            {t('Annual attainment thresholds')}
                                        </summary>
                                        <ul>
                                            {five.thresholds.map(
                                                (threshold, index) => (
                                                    <li key={index}>
                                                        {t(
                                                            'Level :level from :score',
                                                            {
                                                                level:
                                                                    index + 2,
                                                                score: weight(
                                                                    threshold,
                                                                ),
                                                            },
                                                        )}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </details>
                                </div>
                            ) : (
                                <p className="dir-muted">
                                    {t(
                                        'No five-point attainment policy recorded.',
                                    )}
                                </p>
                            )}
                            <div className="b4w-coverage">
                                <p>
                                    {t('Annual plans: :selected / :available', {
                                        selected:
                                            assessment.coverage.selectedAnchors,
                                        available:
                                            assessment.coverage
                                                .availableAnchors,
                                    })}
                                </p>
                                <p>
                                    {count(
                                        assessment.coverage.known,
                                        assessment.coverage.configured,
                                    )}
                                </p>
                            </div>
                            {!assessment.coverage.complete && (
                                <p className="dir-muted">
                                    {t(
                                        'This view covers only the selected annual plans.',
                                    )}
                                </p>
                            )}
                            {assessment.gaps.duplicate_provenance > 0 && (
                                <p>
                                    {t(
                                        'Some results share evidence and are not counted.',
                                    )}
                                </p>
                            )}
                            {assessment.gaps.unavailable +
                                assessment.gaps.scope_changed >
                                0 && (
                                <p>
                                    {t(
                                        'Some indicator definitions or their scope changed.',
                                    )}
                                </p>
                            )}
                            {assessment.gaps.unknown > 0 && (
                                <p>
                                    {t(
                                        'Some configured measures are not yet known.',
                                    )}
                                </p>
                            )}
                            {low.length > 0 && (
                                <ul>
                                    {low.map(({ pillar, element }, index) => (
                                        <li key={pillar + ':' + index}>
                                            {displayLabel(element.label)} ·{' '}
                                            {scaled(element.score, 100)}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>
                    {mode === 'published' && movement && (
                        <B4wPublicationMovement movement={movement} />
                    )}
                    {publication &&
                        (priorYears.length > 0 || annualComparison) && (
                            <Panel title={t('Compare published years')}>
                                <div className="dir-row-actions">
                                    <Combobox
                                        label={t('Earlier publication')}
                                        options={[
                                            {
                                                value: '',
                                                label: t(
                                                    'Choose a published year',
                                                ),
                                            },
                                            ...(annualComparison &&
                                            !priorYears.some(
                                                (choice) =>
                                                    choice.id ===
                                                    annualComparison.prior.id,
                                            )
                                                ? [
                                                      annualComparison.prior,
                                                      ...priorYears,
                                                  ]
                                                : priorYears
                                            ).map((choice) => ({
                                                value: String(choice.id),
                                                label:
                                                    choice.year +
                                                    ' · ' +
                                                    t('Revision :revision', {
                                                        revision:
                                                            choice.revision,
                                                    }),
                                            })),
                                        ]}
                                        value={
                                            annualComparison
                                                ? String(
                                                      annualComparison.prior.id,
                                                  )
                                                : ''
                                        }
                                        onChange={(value) =>
                                            router.get(
                                                url({
                                                    publication: String(
                                                        publication.id,
                                                    ),
                                                    ...(value
                                                        ? {
                                                              compare_publication:
                                                                  value,
                                                          }
                                                        : {}),
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    />
                                    <HelpTip
                                        label={t('Compare published years')}
                                        ariaLabel={t(
                                            'Help with comparing published years',
                                        )}
                                    >
                                        {t(
                                            'The figures are separate published results, not a measure of change.',
                                        )}
                                    </HelpTip>
                                </div>
                                {annualComparison && (
                                    <>
                                        <p className="dir-muted">
                                            {t('Comparability not verified')}
                                        </p>
                                        <table className="b4w-year-table">
                                            <caption className="sr-only">
                                                {t('Compare published years')}
                                            </caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">
                                                        {t('Measure')}
                                                    </th>
                                                    {[
                                                        annualComparison.prior,
                                                        annualComparison.current,
                                                    ].map((column) => (
                                                        <th
                                                            key={column.id}
                                                            scope="col"
                                                        >
                                                            {column.year}
                                                            <small>
                                                                {t(
                                                                    'Revision :revision',
                                                                    {
                                                                        revision:
                                                                            column.revision,
                                                                    },
                                                                )}
                                                            </small>
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <th scope="row">
                                                        {t('B4W score')}
                                                    </th>
                                                    {[
                                                        annualComparison.prior,
                                                        annualComparison.current,
                                                    ].map((column) => (
                                                        <td
                                                            className="dir-num"
                                                            key={column.id}
                                                        >
                                                            {scaled(
                                                                column.score,
                                                                column.scale,
                                                            )}
                                                        </td>
                                                    ))}
                                                </tr>
                                                {pillars.map((pillar) => (
                                                    <tr key={pillar}>
                                                        <th scope="row">
                                                            {t(
                                                                pillarMeta[
                                                                    pillar
                                                                ].label,
                                                            )}
                                                        </th>
                                                        {[
                                                            annualComparison.prior,
                                                            annualComparison.current,
                                                        ].map((column) => (
                                                            <td
                                                                className="dir-num"
                                                                key={column.id}
                                                            >
                                                                {scaled(
                                                                    column
                                                                        .pillars[
                                                                        pillar
                                                                    ],
                                                                    100,
                                                                )}
                                                            </td>
                                                        ))}
                                                    </tr>
                                                ))}
                                                <tr>
                                                    <th scope="row">
                                                        {t('Evidence coverage')}
                                                    </th>
                                                    {[
                                                        annualComparison.prior,
                                                        annualComparison.current,
                                                    ].map((column) => (
                                                        <td key={column.id}>
                                                            {column.known ===
                                                                null ||
                                                            column.configured ===
                                                                null
                                                                ? t('Unknown')
                                                                : column.known +
                                                                  ' / ' +
                                                                  column.configured}
                                                        </td>
                                                    ))}
                                                </tr>
                                            </tbody>
                                        </table>
                                    </>
                                )}
                            </Panel>
                        )}
                    <Panel title={t('Pillar breakdown')}>
                        <div className="b4w-breakdown">
                            {pillars.map((pillar) => (
                                <section
                                    key={pillar}
                                    className="dir-well dir-stack"
                                >
                                    <h3>{t(pillarMeta[pillar].label)}</h3>
                                    <ul>
                                        {assessment.pillars[
                                            pillar
                                        ].elements.map((element, index) => (
                                            <li
                                                key={index}
                                                className="b4w-line"
                                            >
                                                <strong>
                                                    {displayLabel(
                                                        element.label,
                                                    )}
                                                </strong>
                                                <span className="dir-num">
                                                    {scaled(element.score, 100)}
                                                </span>
                                                <small>
                                                    {count(
                                                        element.known,
                                                        element.configured,
                                                    )}
                                                    {element.weight &&
                                                        ' · ' +
                                                            t('Weight') +
                                                            ' ' +
                                                            weight(
                                                                element.weight,
                                                            ) +
                                                            '%'}
                                                </small>
                                                <details className="b4w-detail">
                                                    <summary>
                                                        {t('Indicator details')}
                                                    </summary>
                                                    {element.metrics.map(
                                                        (metric, i) => (
                                                            <div
                                                                className="b4w-metric-row"
                                                                key={i}
                                                            >
                                                                <strong>
                                                                    {metric.label ??
                                                                        t(
                                                                            'Indicator',
                                                                        ) +
                                                                            ' ' +
                                                                            String(
                                                                                i +
                                                                                    1,
                                                                            )}
                                                                </strong>
                                                                <span>
                                                                    {scaled(
                                                                        metric.score,
                                                                        100,
                                                                    )}
                                                                </span>
                                                                <small>
                                                                    {t(
                                                                        'Actual',
                                                                    )}
                                                                    :{' '}
                                                                    {number(
                                                                        metric.actual,
                                                                    )}{' '}
                                                                    {metric.unit ??
                                                                        ''}{' '}
                                                                    ·{' '}
                                                                    {t(
                                                                        'Target',
                                                                    )}
                                                                    :{' '}
                                                                    {number(
                                                                        metric.target,
                                                                    )}{' '}
                                                                    {metric.unit ??
                                                                        ''}
                                                                </small>
                                                                {metric.weight && (
                                                                    <small>
                                                                        {t(
                                                                            'Weight',
                                                                        )}
                                                                        :{' '}
                                                                        {weight(
                                                                            metric.weight,
                                                                        )}
                                                                        %
                                                                    </small>
                                                                )}
                                                            </div>
                                                        ),
                                                    )}
                                                </details>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            ))}
                        </div>
                    </Panel>
                    <Panel
                        title={tableTitle}
                        actions={
                            <Segmented
                                label={t('Attribution view')}
                                value={lens}
                                items={[
                                    { id: 'domains', label: t('Domains') },
                                    { id: 'functions', label: t('Functions') },
                                ]}
                                onChange={(v) => setLens(v as Lens)}
                            />
                        }
                    >
                        <p className="dir-muted">
                            {t(
                                'Both views attribute the same points. Do not add them together.',
                            )}
                        </p>
                        <div className="b4w-breakdown">
                            {Object.entries(assessment.lenses[lens]).map(
                                ([group, rows]) => (
                                    <section
                                        key={group}
                                        className="dir-well dir-stack"
                                    >
                                        <h3>
                                            {t(
                                                groups[
                                                    group as keyof typeof groups
                                                ],
                                            )}
                                        </h3>
                                        {!pillars.some(
                                            (pillar) =>
                                                Number(
                                                    rows[pillar].configured,
                                                ) > 0,
                                        ) && (
                                            <p className="dir-muted">
                                                {t('No configured indicators')}
                                            </p>
                                        )}
                                        {pillars
                                            .filter(
                                                (pillar) =>
                                                    Number(
                                                        rows[pillar].configured,
                                                    ) > 0,
                                            )
                                            .map((pillar) => {
                                                const row = rows[pillar];
                                                return (
                                                    <div
                                                        className="b4w-line"
                                                        key={pillar}
                                                    >
                                                        <strong>
                                                            {t(
                                                                pillarMeta[
                                                                    pillar
                                                                ].label,
                                                            )}
                                                        </strong>
                                                        <span>
                                                            {t('Points')}:{' '}
                                                            {number(row.points)}
                                                        </span>
                                                        <small>
                                                            {t('Known points')}:{' '}
                                                            {Number(
                                                                row.known,
                                                            ) === 0
                                                                ? '—'
                                                                : number(
                                                                      row.knownPoints,
                                                                  )}{' '}
                                                            ·{' '}
                                                            {t(
                                                                'Known weight :known / :configured',
                                                                {
                                                                    known: number(
                                                                        row.known,
                                                                    ),
                                                                    configured:
                                                                        number(
                                                                            row.configured,
                                                                        ),
                                                                },
                                                            )}
                                                        </small>
                                                    </div>
                                                );
                                            })}
                                    </section>
                                ),
                            )}
                        </div>
                    </Panel>
                </>
            )}
            {review && (
                <Panel
                    title={
                        review.previousRevision === null
                            ? t('Issue scorecard')
                            : t('Issue correction')
                    }
                >
                    <form className="dir-form" onSubmit={requestReview}>
                        <label className="dir-field">
                            {t('Reason for issue')}
                            <textarea
                                className="dir-textarea"
                                rows={2}
                                required
                                maxLength={500}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </label>
                        <div className="dir-row-actions">
                            <Button
                                variant="primary"
                                type="submit"
                                loading={busy}
                                disabled={reason.trim() === ''}
                            >
                                {review.previousRevision === null
                                    ? t('Issue scorecard')
                                    : t('Issue correction')}
                            </Button>
                            <Button
                                disabled={busy}
                                onClick={() => {
                                    setReview(null);
                                    setReason('');
                                    setReviewError('');
                                }}
                            >
                                {t('Cancel review')}
                            </Button>
                        </div>
                    </form>
                </Panel>
            )}
            {history.length > 0 && (
                <Panel title={t('Publication history')}>
                    <ul className="dir-row-actions">
                        {history.map((item) => (
                            <li key={item.id}>
                                <Link
                                    href={url({ publication: String(item.id) })}
                                    aria-current={
                                        publication?.id === item.id
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {t('Publication :number', {
                                        number: item.revision,
                                    })}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </div>
    );
}
