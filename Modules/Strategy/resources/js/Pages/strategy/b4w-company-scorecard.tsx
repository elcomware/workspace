import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    CircleAlert,
    Gauge,
    GitBranch,
    Layers,
    ListTree,
    Network,
    ShieldCheck,
    Target,
    UsersRound,
} from 'lucide-react';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { B4wAttainmentEditor } from '../../Components/strategy/B4wAttainmentEditor';
import {
    B4wPublicationMovement,
    type Movement,
} from '../../Components/strategy/B4wPublicationMovement';
import '@Modules/Strategy/resources/css/strategy.css';
import '@Modules/Strategy/resources/css/b4w-premium.css';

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
                    {t('Strategy')}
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
                className="b4w-context"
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
                <div className="b4w-context-line">
                    <p className="dir-muted">
                        {publication
                            ? t('Publication :number', {
                                  number: publication.revision,
                              })
                            : t('Company draft for selected annual plans')}
                    </p>
                    {assessment && (
                        <p className="dir-muted">
                            {fmt.date(assessment.period.start)} –{' '}
                            {fmt.date(assessment.period.end)} ·{' '}
                            {t('Evidence as of :date', {
                                date: fmt.date(assessment.period.asOf),
                            })}
                        </p>
                    )}
                </div>
                {review && (
                    <p role="status" className="b4w-review-ready">
                        <ShieldCheck size={17} aria-hidden />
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
            </Panel>
            <div className="b4w-desk">
                <div className="b4w-main-column">
                    {assessment === null ? (
                        <Panel title={t('No B4W rules for this year')}>
                            <p>
                                {t(
                                    'Choose a year with recorded scorecard rules.',
                                )}
                            </p>
                        </Panel>
                    ) : (
                        <>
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
                                            five
                                                ? five.score
                                                : assessment.score,
                                            five ? 5 : 100,
                                        )}
                                    </strong>
                                    <ScoreMeter value={assessment.score} />
                                    <HelpTip
                                        label={t(
                                            'How the B4W score is calculated',
                                        )}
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
                                                        ? five.pillars[pillar]
                                                              .score
                                                        : assessment.pillars[
                                                              pillar
                                                          ].score,
                                                    five ? 5 : 100,
                                                )}
                                            </strong>
                                            <ScoreMeter
                                                value={
                                                    assessment.pillars[pillar]
                                                        .score
                                                }
                                            />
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
                            {mode === 'published' && !review && movement && (
                                <B4wPublicationMovement movement={movement} />
                            )}
                            {publication &&
                                !review &&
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
                                                            annualComparison
                                                                .prior.id,
                                                    )
                                                        ? [
                                                              annualComparison.prior,
                                                              ...priorYears,
                                                          ]
                                                        : priorYears
                                                    ).map((choice) => ({
                                                        value: String(
                                                            choice.id,
                                                        ),
                                                        label:
                                                            choice.year +
                                                            ' · ' +
                                                            t(
                                                                'Revision :revision',
                                                                {
                                                                    revision:
                                                                        choice.revision,
                                                                },
                                                            ),
                                                    })),
                                                ]}
                                                value={
                                                    annualComparison
                                                        ? String(
                                                              annualComparison
                                                                  .prior.id,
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
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            />
                                            <HelpTip
                                                label={t(
                                                    'Compare published years',
                                                )}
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
                                                    {t(
                                                        'Comparability not verified',
                                                    )}
                                                </p>
                                                <table className="b4w-year-table">
                                                    <caption className="sr-only">
                                                        {t(
                                                            'Compare published years',
                                                        )}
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
                                                                    key={
                                                                        column.id
                                                                    }
                                                                    scope="col"
                                                                >
                                                                    {
                                                                        column.year
                                                                    }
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
                                                                    key={
                                                                        column.id
                                                                    }
                                                                >
                                                                    {scaled(
                                                                        column.score,
                                                                        column.scale,
                                                                    )}
                                                                </td>
                                                            ))}
                                                        </tr>
                                                        {pillars.map(
                                                            (pillar) => (
                                                                <tr
                                                                    key={pillar}
                                                                >
                                                                    <th scope="row">
                                                                        {t(
                                                                            pillarMeta[
                                                                                pillar
                                                                            ]
                                                                                .label,
                                                                        )}
                                                                    </th>
                                                                    {[
                                                                        annualComparison.prior,
                                                                        annualComparison.current,
                                                                    ].map(
                                                                        (
                                                                            column,
                                                                        ) => (
                                                                            <td
                                                                                className="dir-num"
                                                                                key={
                                                                                    column.id
                                                                                }
                                                                            >
                                                                                {scaled(
                                                                                    column
                                                                                        .pillars[
                                                                                        pillar
                                                                                    ],
                                                                                    100,
                                                                                )}
                                                                            </td>
                                                                        ),
                                                                    )}
                                                                </tr>
                                                            ),
                                                        )}
                                                        <tr>
                                                            <th scope="row">
                                                                {t(
                                                                    'Evidence coverage',
                                                                )}
                                                            </th>
                                                            {[
                                                                annualComparison.prior,
                                                                annualComparison.current,
                                                            ].map((column) => (
                                                                <td
                                                                    key={
                                                                        column.id
                                                                    }
                                                                >
                                                                    {column.known ===
                                                                        null ||
                                                                    column.configured ===
                                                                        null
                                                                        ? t(
                                                                              'Unknown',
                                                                          )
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
                            <Panel
                                title={t('Pillar breakdown')}
                                actions={<ListTree size={17} aria-hidden />}
                            >
                                <div className="b4w-table-scroll">
                                    <table className="b4w-breakdown-table">
                                        <caption className="sr-only">
                                            {t('Pillar breakdown')}
                                        </caption>
                                        <thead>
                                            <tr>
                                                <th scope="col">
                                                    {t('Measure')}
                                                </th>
                                                <th scope="col">
                                                    {t('Score')} / 100
                                                </th>
                                                <th scope="col">
                                                    {t('Weight')}
                                                </th>
                                                <th scope="col">
                                                    {t('Evidence coverage')}
                                                </th>
                                            </tr>
                                        </thead>
                                        {pillars.map((pillar) => {
                                            const result =
                                                assessment.pillars[pillar];
                                            const { label, icon: Icon } =
                                                pillarMeta[pillar];
                                            return (
                                                <tbody
                                                    key={pillar}
                                                    data-pillar={pillar}
                                                >
                                                    <tr className="b4w-pillar-row">
                                                        <th scope="row">
                                                            <span className="b4w-pillar-label">
                                                                <Icon
                                                                    size={17}
                                                                    aria-hidden
                                                                />
                                                                {t(label)}
                                                            </span>
                                                        </th>
                                                        <td className="dir-num">
                                                            {scaled(
                                                                result.score,
                                                                100,
                                                            )}
                                                        </td>
                                                        <td colSpan={2}>
                                                            {result.elements
                                                                .length === 0
                                                                ? t(
                                                                      'No configured indicators',
                                                                  )
                                                                : null}
                                                        </td>
                                                    </tr>
                                                    {result.elements.map(
                                                        (element, index) => (
                                                            <ElementRows
                                                                key={index}
                                                                element={
                                                                    element
                                                                }
                                                                displayLabel={
                                                                    displayLabel
                                                                }
                                                                scaled={scaled}
                                                                weight={weight}
                                                                count={count}
                                                                t={t}
                                                            />
                                                        ),
                                                    )}
                                                </tbody>
                                            );
                                        })}
                                    </table>
                                </div>
                            </Panel>
                            <section className="b4w-attribution">
                                <TabList
                                    id="b4w-attribution"
                                    attached
                                    label={t('Attribution view')}
                                    value={lens}
                                    items={[
                                        {
                                            id: 'domains',
                                            label: t('Domain attribution'),
                                            icon: Layers,
                                            panelId: 'b4w-attribution-panel',
                                        },
                                        {
                                            id: 'functions',
                                            label: t('Function attribution'),
                                            icon: Network,
                                            panelId: 'b4w-attribution-panel',
                                        },
                                    ]}
                                    onChange={setLens}
                                />
                                <div
                                    className="b4w-attribution-body"
                                    role="tabpanel"
                                    id="b4w-attribution-panel"
                                    aria-labelledby={
                                        'b4w-attribution-tab-' + lens
                                    }
                                >
                                    <p className="dir-muted">
                                        {t(
                                            'Both views attribute the same points. Do not add them together.',
                                        )}
                                    </p>
                                    <div className="b4w-table-scroll">
                                        <table className="b4w-attribution-table">
                                            <caption className="sr-only">
                                                {t(
                                                    lens === 'domains'
                                                        ? 'Domain attribution'
                                                        : 'Function attribution',
                                                )}
                                            </caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">
                                                        {t(
                                                            lens === 'domains'
                                                                ? 'Domain'
                                                                : 'Responsibility',
                                                        )}
                                                    </th>
                                                    {pillars.map((pillar) => (
                                                        <th
                                                            key={pillar}
                                                            scope="col"
                                                        >
                                                            {t(
                                                                pillarMeta[
                                                                    pillar
                                                                ].label,
                                                            )}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {Object.entries(
                                                    assessment.lenses[lens],
                                                ).map(([group, rows]) => (
                                                    <tr key={group}>
                                                        <th scope="row">
                                                            {t(
                                                                groups[
                                                                    group as keyof typeof groups
                                                                ],
                                                            )}
                                                            {!pillars.some(
                                                                (pillar) =>
                                                                    Number(
                                                                        rows[
                                                                            pillar
                                                                        ]
                                                                            .configured,
                                                                    ) > 0,
                                                            ) && (
                                                                <small>
                                                                    {t(
                                                                        'Not configured',
                                                                    )}
                                                                </small>
                                                            )}
                                                        </th>
                                                        {pillars.map(
                                                            (pillar) => {
                                                                const row =
                                                                    rows[
                                                                        pillar
                                                                    ];
                                                                return (
                                                                    <td
                                                                        key={
                                                                            pillar
                                                                        }
                                                                        data-pillar={
                                                                            pillar
                                                                        }
                                                                    >
                                                                        {Number(
                                                                            row.configured,
                                                                        ) ===
                                                                        0 ? (
                                                                            <span
                                                                                className="dir-muted"
                                                                                title={t(
                                                                                    'No configured indicators',
                                                                                )}
                                                                            >
                                                                                —
                                                                            </span>
                                                                        ) : (
                                                                            <>
                                                                                <strong>
                                                                                    {number(
                                                                                        row.points,
                                                                                    )}
                                                                                </strong>
                                                                                {row.points ===
                                                                                    null && (
                                                                                    <small>
                                                                                        {t(
                                                                                            'Unknown',
                                                                                        )}
                                                                                    </small>
                                                                                )}
                                                                                {row.points ===
                                                                                null ? (
                                                                                    <div className="b4w-known-detail">
                                                                                        <small>
                                                                                            {t(
                                                                                                'Known points',
                                                                                            )}
                                                                                            :{' '}
                                                                                            {Number(
                                                                                                row.known,
                                                                                            ) ===
                                                                                            0
                                                                                                ? '—'
                                                                                                : number(
                                                                                                      row.knownPoints,
                                                                                                  )}
                                                                                        </small>
                                                                                        <small>
                                                                                            {t(
                                                                                                'Known weight :known / :configured',
                                                                                                {
                                                                                                    known: weight(
                                                                                                        row.known,
                                                                                                    ),
                                                                                                    configured:
                                                                                                        weight(
                                                                                                            row.configured,
                                                                                                        ),
                                                                                                },
                                                                                            )}
                                                                                        </small>
                                                                                    </div>
                                                                                ) : (
                                                                                    <HelpTip
                                                                                        label={t(
                                                                                            'Evidence coverage',
                                                                                        )}
                                                                                    >
                                                                                        {t(
                                                                                            'Known points',
                                                                                        )}
                                                                                        :{' '}
                                                                                        {number(
                                                                                            row.knownPoints,
                                                                                        )}{' '}
                                                                                        ·{' '}
                                                                                        {t(
                                                                                            'Known weight :known / :configured',
                                                                                            {
                                                                                                known: weight(
                                                                                                    row.known,
                                                                                                ),
                                                                                                configured:
                                                                                                    weight(
                                                                                                        row.configured,
                                                                                                    ),
                                                                                            },
                                                                                        )}
                                                                                    </HelpTip>
                                                                                )}
                                                                            </>
                                                                        )}
                                                                    </td>
                                                                );
                                                            },
                                                        )}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>
                        </>
                    )}
                </div>
                <aside
                    className="b4w-side-column"
                    aria-label={t('Evidence coverage')}
                >
                    {assessment && (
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
                    )}
                    {review && (
                        <Panel
                            title={
                                review.previousRevision === null
                                    ? t('Issue scorecard')
                                    : t('Issue correction')
                            }
                        >
                            {review.previousRevision !== null && (
                                <div className="b4w-review-notice">
                                    <ShieldCheck size={16} aria-hidden />
                                    <span>
                                        {t('Publication :number', {
                                            number: review.previousRevision,
                                        })}
                                    </span>
                                </div>
                            )}
                            <form className="dir-form" onSubmit={requestReview}>
                                <label className="dir-field">
                                    {t('Reason for issue')}
                                    <textarea
                                        className="dir-textarea"
                                        rows={2}
                                        required
                                        maxLength={500}
                                        value={reason}
                                        onChange={(e) =>
                                            setReason(e.target.value)
                                        }
                                    />
                                </label>
                                <div className="b4w-review-actions">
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
                    {currentRule !== null && !review && (
                        <B4wAttainmentEditor
                            key={currentRule.id}
                            url={view}
                            year={year}
                            version={currentRule.id}
                            thresholds={five?.thresholds ?? null}
                        />
                    )}
                    {history.length > 0 && (
                        <Panel title={t('Publication history')}>
                            <ul className="b4w-history">
                                {history.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={url({
                                                publication: String(item.id),
                                            })}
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
                </aside>
            </div>
        </div>
    );
}

function ElementRows({
    element,
    displayLabel,
    scaled,
    weight,
    count,
    t,
}: {
    element: Element;
    displayLabel: (label: Element['label']) => string;
    scaled: (value: string | null, max: number) => string;
    weight: (value: string | null) => string;
    count: (known: number, configured: number) => string;
    t: ReturnType<typeof useT>['t'];
}) {
    const [expanded, setExpanded] = useState(false);
    const detailsId = useId();
    return (
        <>
            <tr className="b4w-element-row">
                <th scope="row">
                    <Button
                        variant="ghost"
                        size="sm"
                        className="b4w-element-toggle"
                        aria-expanded={expanded}
                        aria-controls={detailsId}
                        onClick={() => setExpanded(!expanded)}
                    >
                        <ChevronLeft
                            size={15}
                            aria-hidden
                            data-expanded={expanded}
                        />
                        {displayLabel(element.label)}
                    </Button>
                </th>
                <td className="dir-num">{scaled(element.score, 100)}</td>
                <td>
                    {element.weight === null
                        ? '—'
                        : weight(element.weight) + '%'}
                </td>
                <td>{count(element.known, element.configured)}</td>
            </tr>
            <tr id={detailsId} hidden={!expanded} className="b4w-expanded-row">
                <td colSpan={4}>
                    <div className="b4w-indicator-grid">
                        <span>{t('Indicator')}</span>
                        <span>{t('Actual')}</span>
                        <span>{t('Target')}</span>
                        <span>{t('Weight')}</span>
                        <span>{t('Score')} / 100</span>
                        {element.metrics.map((metric, i) => (
                            <div className="b4w-indicator-row" key={i}>
                                <strong>
                                    {metric.label ??
                                        t('Indicator') + ' ' + String(i + 1)}
                                </strong>
                                <span>
                                    {weight(metric.actual)} {metric.unit ?? ''}
                                </span>
                                <span>
                                    {weight(metric.target)} {metric.unit ?? ''}
                                </span>
                                <span>
                                    {metric.weight === null
                                        ? '—'
                                        : weight(metric.weight) + '%'}
                                </span>
                                <strong>{scaled(metric.score, 100)}</strong>
                            </div>
                        ))}
                    </div>
                </td>
            </tr>
        </>
    );
}

function ScoreMeter({ value }: { value: string | null }) {
    if (value === null) return null;
    const score = Number(value);
    if (!Number.isFinite(score) || score < 0 || score > 100) return null;
    return (
        <span className="b4w-score-meter" aria-hidden>
            <span style={{ inlineSize: score + '%' }} />
        </span>
    );
}
