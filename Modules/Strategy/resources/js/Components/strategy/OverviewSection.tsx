import { useFormat } from '@/lib/format';
import { msg, useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { useState, type CSSProperties } from 'react';
import {
    Activity,
    Coins,
    UsersRound,
    Network,
    GraduationCap,
    type LucideIcon,
    AlertTriangle,
    CheckCircle2,
    Clock,
    Compass,
    Gavel,
    FileText,
    Rocket,
    Target,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SegmentMeter } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import {
    perspectiveLabel,
    perspectiveQuestion,
    fmtConfidence,
    fmtDate,
    fmtNum,
    type DecisionItem,
    type DirectionData,
    type DirectionSection,
    type PlanInfo,
} from './types';

function OverviewMetric({
    label,
    icon: Icon,
    value,
    detail,
    percent,
    href,
    color,
}: {
    label: string;
    icon: LucideIcon;
    value: string | number;
    detail?: string;
    percent: number;
    href: string;
    color: string;
}) {
    const formatter = useFormat();
    return (
        <Link
            href={href}
            className="dir-overview-metric"
            style={{ '--dir-metric-color': color } as CSSProperties}
        >
            <span className="dir-metric-icon">
                <Icon size={24} aria-hidden="true" />
            </span>
            <div className="dir-metric-content">
                <span className="dir-eyebrow">{label}</span>
                <div className="dir-metric-value">
                    <strong>{value}</strong>
                    {detail && <small>{detail}</small>}
                </div>
                <div className="dir-metric-meter">
                    <SegmentMeter continuous value={percent} color={color} />
                    <small className="dir-num">
                        {formatter.percent(percent / 100)}
                    </small>
                </div>
            </div>
        </Link>
    );
}

export function OverviewSection({
    data,
    plan,
    base,
    onOpenRecord,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    onOpenRecord: (section: DirectionSection, recordId: number) => void;
}) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const decisionKinds: Record<string, string> = {
        'Objective recovery': msg('Objective recovery'),
        'Initiative decision': msg('Initiative decision'),
        'Quarterly review': msg('Quarterly review'),
    };
    const decisionPercent = (value: number) =>
        formatter.percent(value / 100, Number.isInteger(value) ? 0 : 1);
    const decisionReason = (reason: DecisionItem['reason']) => {
        switch (reason.type) {
            case 'objective':
                return t('Off track at :progress (confidence :confidence).', {
                    progress: decisionPercent(reason.progress),
                    confidence: decisionPercent(reason.confidence),
                });
            case 'paused':
                return t('Paused — confirm resume date or reallocate budget.');
            case 'behind':
                return t('Behind plan (:progress).', {
                    progress: decisionPercent(reason.progress),
                });
            case 'agenda':
                return tc(
                    ':count agenda item ready for review.|:count agenda items ready for review.',
                    reason.count,
                );
        }
    };
    const [watchExpanded, setWatchExpanded] = useState(false);
    const [recentExpanded, setRecentExpanded] = useState(false);
    const [decisionsExpanded, setDecisionsExpanded] = useState(false);
    const planParam = plan ? `plan=${plan.id}&` : '';
    const linkTo = (sec: DirectionSection) =>
        `${base}?${planParam}section=${sec}`;

    const objs = data.objectives;
    const onTrackObjectives = objs.filter(
        (o) => o.status === 'on_track' || o.status === 'achieved',
    );
    const allKrs = objs.flatMap((o) => o.keyResults);
    const avgKrProgress = allKrs.length
        ? Math.round(
              allKrs.reduce((sum, kr) => sum + kr.progress, 0) / allKrs.length,
          )
        : 0;
    const atRiskInits = data.initiatives.filter(
        (i) => i.health === 'at_risk' || i.health === 'off_track',
    ).length;

    const atRiskObjectives = objs
        .filter((o) => o.status === 'off_track' || o.status === 'at_risk')
        .sort(
            (a, b) =>
                (a.status === 'off_track' ? -1 : 1) -
                (b.status === 'off_track' ? -1 : 1),
        );
    const atRiskKpis = data.kpis
        .filter((k) => k.status === 'off_track' || k.status === 'at_risk')
        .sort(
            (a, b) =>
                (a.status === 'off_track' ? -1 : 1) -
                (b.status === 'off_track' ? -1 : 1),
        );

    const watchKpiLimit = Math.max(1, 3 - Math.min(atRiskObjectives.length, 2));
    const activeYear = data.activeYear ?? plan?.start ?? 0;
    const totalYears = plan ? Math.max(1, plan.end - plan.start + 1) : 1;
    const yearNumber = plan
        ? Math.min(totalYears, Math.max(1, activeYear - plan.start + 1))
        : 1;
    const elapsed = plan?.elapsedPercent ?? 0;

    return (
        <div className="dir-stack dir-overview" data-workspace="direction">
            <div className="dir-overview-columns">
                <div className="dir-overview-main">
                    <div className="dir-kpis">
                        <OverviewMetric
                            label={t('Objectives on track')}
                            icon={Target}
                            value={formatter.number(onTrackObjectives.length)}
                            detail={t('of :total', {
                                total: formatter.number(objs.length),
                            })}
                            href={linkTo('okrs')}
                            percent={
                                objs.length
                                    ? Math.round(
                                          (onTrackObjectives.length /
                                              objs.length) *
                                              100,
                                      )
                                    : 0
                            }
                            color="var(--success)"
                        />
                        {allKrs.length > 0 && (
                            <OverviewMetric
                                label={t('Average key result progress')}
                                icon={Compass}
                                value={formatter.percent(avgKrProgress / 100)}
                                percent={avgKrProgress}
                                href={linkTo('okrs')}
                                color="var(--ws)"
                            />
                        )}
                        <OverviewMetric
                            label={t('Initiatives needing attention')}
                            icon={Rocket}
                            value={formatter.number(atRiskInits)}
                            detail={t('of :total', {
                                total: formatter.number(
                                    data.initiatives.length,
                                ),
                            })}
                            href={linkTo('initiatives')}
                            percent={
                                data.initiatives.length
                                    ? Math.round(
                                          (atRiskInits /
                                              data.initiatives.length) *
                                              100,
                                      )
                                    : 0
                            }
                            color="var(--warning)"
                        />
                        {plan && (
                            <OverviewMetric
                                label={t('Plan period')}
                                icon={Clock}
                                value={t('Year :year of :total', {
                                    year: yearNumber,
                                    total: totalYears,
                                })}
                                percent={elapsed}
                                href={linkTo('annual')}
                                color="var(--accent)"
                            />
                        )}
                    </div>

                    {/* 2. Off track & at risk watchlist */}
                    <Panel
                        className="dir-overview-watch"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm tone-warning">
                                    <AlertTriangle
                                        size={17}
                                        aria-hidden="true"
                                    />
                                </span>
                                {t('Off track and at risk')}
                            </span>
                        }
                        actions={
                            (atRiskObjectives.length > 2 ||
                                atRiskKpis.length > watchKpiLimit) && (
                                <Button
                                    size="sm"
                                    aria-expanded={watchExpanded}
                                    onClick={() =>
                                        setWatchExpanded(!watchExpanded)
                                    }
                                >
                                    {watchExpanded
                                        ? t('Show less')
                                        : t('Show all :count', {
                                              count:
                                                  atRiskObjectives.length +
                                                  atRiskKpis.length,
                                          })}
                                </Button>
                            )
                        }
                    >
                        {atRiskObjectives.length === 0 &&
                        atRiskKpis.length === 0 ? (
                            <p className="dir-muted">
                                {t('No objectives or indicators flagged.')}
                            </p>
                        ) : (
                            <div className="dir-feed dir-watch-table">
                                <div
                                    className="dir-watch-heading"
                                    aria-hidden="true"
                                >
                                    <span>{t('Name')}</span>
                                    <span>{t('Type')}</span>
                                    <span>{t('Progress')}</span>
                                    <span>{t('Status')}</span>
                                </div>
                                {atRiskObjectives
                                    .slice(0, watchExpanded ? undefined : 2)
                                    .map((obj) => (
                                        <button
                                            key={`o-${obj.id}`}
                                            type="button"
                                            className="dir-feed-row dir-watch-row"
                                            onClick={() =>
                                                onOpenRecord('okrs', obj.id)
                                            }
                                        >
                                            <div className="dir-watch-item">
                                                <PersonAvatar
                                                    id={obj.ownerId}
                                                    name={obj.ownerName}
                                                    size={24}
                                                />
                                                <div className="dir-feed-main">
                                                    <strong>{obj.title}</strong>
                                                    <small>
                                                        {perspectiveLabel(
                                                            obj.perspectiveCode,
                                                            obj.perspectiveName,
                                                            t,
                                                        )}{' '}
                                                        · {obj.unitName}
                                                    </small>
                                                </div>
                                            </div>
                                            <span className="dir-watch-type">
                                                {t('Objective')}
                                            </span>
                                            <span className="dir-watch-progress">
                                                <strong className="dir-num">
                                                    {formatter.percent(
                                                        obj.progress / 100,
                                                    )}
                                                </strong>
                                                <SegmentMeter
                                                    continuous
                                                    value={obj.progress}
                                                    color={
                                                        obj.status ===
                                                        'off_track'
                                                            ? 'var(--danger)'
                                                            : 'var(--warning)'
                                                    }
                                                />
                                            </span>
                                            <StatusPill status={obj.status} />
                                        </button>
                                    ))}
                                {atRiskKpis
                                    .slice(
                                        0,
                                        watchExpanded
                                            ? undefined
                                            : watchKpiLimit,
                                    )
                                    .map((kpi) => (
                                        <button
                                            key={`k-${kpi.id}`}
                                            type="button"
                                            className="dir-feed-row dir-watch-row"
                                            onClick={() =>
                                                onOpenRecord('kpis', kpi.id)
                                            }
                                        >
                                            <div className="dir-feed-main">
                                                <strong>{kpi.name}</strong>
                                                <small>
                                                    {t(
                                                        'Indicator · :actual of :target',
                                                        {
                                                            actual: fmtNum(
                                                                formatter,
                                                                kpi.actual,
                                                                kpi.unit,
                                                            ),
                                                            target: fmtNum(
                                                                formatter,
                                                                kpi.target,
                                                                kpi.unit,
                                                            ),
                                                        },
                                                    )}
                                                </small>
                                            </div>
                                            <span className="dir-watch-type">
                                                {t('Indicator')}
                                            </span>
                                            <span className="dir-watch-progress">
                                                {kpi.attainment !== null ? (
                                                    <>
                                                        <strong className="dir-num">
                                                            {formatter.percent(
                                                                kpi.attainment /
                                                                    100,
                                                            )}
                                                        </strong>
                                                        <SegmentMeter
                                                            continuous
                                                            value={
                                                                kpi.attainment
                                                            }
                                                            color={
                                                                kpi.status ===
                                                                'off_track'
                                                                    ? 'var(--danger)'
                                                                    : 'var(--warning)'
                                                            }
                                                        />
                                                    </>
                                                ) : (
                                                    '—'
                                                )}
                                            </span>
                                            <StatusPill status={kpi.status} />
                                        </button>
                                    ))}
                            </div>
                        )}
                    </Panel>

                    {/* 3. Single clear Balanced Scorecard perspective summary (no duplicate bar chart) */}
                    <Panel
                        className="dir-overview-perspectives"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm">
                                    <CheckCircle2
                                        size={17}
                                        aria-hidden="true"
                                    />
                                </span>
                                {t('Progress by perspective')}
                                <HelpTip
                                    label={t('Balanced Scorecard perspectives')}
                                >
                                    {t(
                                        'Average progress across active objectives.',
                                    )}{' '}
                                    {t(
                                        'We view the strategy from four connected angles: Financial (sustainability), Customer (value to partners), Internal process (speed and quality), and Learning and growth (team capability).',
                                    )}
                                </HelpTip>
                            </span>
                        }
                    >
                        <div className="dir-persp-list">
                            {data.perspectives.map((p) => {
                                const Icon =
                                    (
                                        {
                                            financial: Coins,
                                            customer: UsersRound,
                                            process: Network,
                                            learning: GraduationCap,
                                        } as Record<string, LucideIcon>
                                    )[p.code] ?? Target;
                                return (
                                    <div key={p.id} className="dir-persp-row">
                                        <span
                                            className="dir-persp-icon"
                                            style={{
                                                color: `var(${p.colorToken})`,
                                            }}
                                        >
                                            <Icon
                                                size={20}
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span className="dir-persp-name">
                                            <strong>
                                                {perspectiveLabel(
                                                    p.code,
                                                    p.name,
                                                    t,
                                                )}
                                            </strong>
                                            <small>
                                                {[
                                                    perspectiveQuestion(
                                                        p.code,
                                                        p.name,
                                                        p.description,
                                                        t,
                                                    ),
                                                    tc(
                                                        ':count objective|:count objectives',
                                                        p.objectiveCount,
                                                    ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </small>
                                        </span>
                                        <SegmentMeter
                                            continuous
                                            value={p.averageProgress}
                                            color={`var(${p.colorToken})`}
                                        />
                                        <b className="dir-num">
                                            {formatter.percent(
                                                p.averageProgress / 100,
                                            )}
                                        </b>
                                    </div>
                                );
                            })}
                        </div>
                    </Panel>
                </div>
                <div className="dir-overview-side">
                    {/* 1. Decisions needed this week */}
                    <Panel
                        className="dir-overview-decisions"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm tone-warning">
                                    <Gavel size={17} aria-hidden="true" />
                                </span>
                                {t('Needs a decision this week')}
                                <HelpTip label={t('Decisions needed')}>
                                    {t(
                                        'Items that are off track, paused, or scheduled for review.',
                                    )}
                                </HelpTip>
                            </span>
                        }
                    >
                        {data.decisionsNeeded.length === 0 ? (
                            <p className="dir-muted">
                                {t('No decisions waiting this week.')}
                            </p>
                        ) : (
                            <div className="dir-feed">
                                {data.decisionsNeeded
                                    .slice(0, decisionsExpanded ? undefined : 3)
                                    .map((d) => (
                                        <div
                                            key={d.id}
                                            className="dir-decision-row"
                                        >
                                            <span className="v-icon-tile is-sm tone-warning">
                                                {d.section === 'okrs' ? (
                                                    <Target
                                                        size={15}
                                                        aria-hidden
                                                    />
                                                ) : d.section ===
                                                  'initiatives' ? (
                                                    <Rocket
                                                        size={15}
                                                        aria-hidden
                                                    />
                                                ) : (
                                                    <Gavel
                                                        size={15}
                                                        aria-hidden
                                                    />
                                                )}
                                            </span>
                                            <div className="dir-feed-main">
                                                <strong>{d.title}</strong>
                                                <small>
                                                    {decisionKinds[d.kind]
                                                        ? t(
                                                              decisionKinds[
                                                                  d.kind
                                                              ],
                                                          )
                                                        : d.kind}
                                                    {d.scheduledOn
                                                        ? ` · ${fmtDate(formatter, d.scheduledOn)}`
                                                        : ''}{' '}
                                                    · {decisionReason(d.reason)}
                                                </small>
                                            </div>
                                            <div className="dir-row-actions">
                                                <StatusPill status={d.status} />
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        onOpenRecord(
                                                            d.section,
                                                            d.recordId,
                                                        )
                                                    }
                                                >
                                                    {t('Open')}
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                {data.decisionsNeeded.length > 3 && (
                                    <div className="dir-row-actions">
                                        <Button
                                            size="sm"
                                            aria-expanded={decisionsExpanded}
                                            onClick={() =>
                                                setDecisionsExpanded(
                                                    !decisionsExpanded,
                                                )
                                            }
                                        >
                                            {decisionsExpanded
                                                ? t('Show less')
                                                : t('Show all :count', {
                                                      count: data
                                                          .decisionsNeeded
                                                          .length,
                                                  })}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </Panel>
                    {/* 4. Recent check-ins */}
                    <Panel
                        className="dir-overview-checkins"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm">
                                    <Activity size={17} aria-hidden="true" />
                                </span>
                                {t('Recent check-ins')}
                            </span>
                        }
                        actions={
                            data.recentCheckins.length > 3 && (
                                <Button
                                    size="sm"
                                    aria-expanded={recentExpanded}
                                    onClick={() =>
                                        setRecentExpanded(!recentExpanded)
                                    }
                                >
                                    {recentExpanded
                                        ? t('Show less')
                                        : t('Show all :count', {
                                              count: data.recentCheckins.length,
                                          })}
                                </Button>
                            )
                        }
                    >
                        {data.recentCheckins.length === 0 ? (
                            <p className="dir-muted">
                                {t(
                                    'Record a key result check-in to start the activity feed.',
                                )}
                            </p>
                        ) : (
                            <div className="dir-feed">
                                {data.recentCheckins
                                    .slice(0, recentExpanded ? undefined : 3)
                                    .map((ci) => (
                                        <button
                                            key={ci.id}
                                            type="button"
                                            className="dir-feed-row"
                                            onClick={() => {
                                                if (ci.objectiveId) {
                                                    onOpenRecord(
                                                        'okrs',
                                                        ci.objectiveId,
                                                    );
                                                }
                                            }}
                                        >
                                            <PersonAvatar
                                                id={ci.byId ?? undefined}
                                                name={ci.by}
                                                size={24}
                                            />
                                            <div className="dir-feed-main">
                                                <strong>
                                                    {ci.keyResultTitle}
                                                </strong>
                                                <small>
                                                    {fmtDate(
                                                        formatter,
                                                        ci.date,
                                                    )}{' '}
                                                    ·{' '}
                                                    {fmtConfidence(
                                                        formatter,
                                                        ci.confidence,
                                                        t,
                                                    )}
                                                </small>
                                            </div>
                                            <span className="dir-badge is-accent dir-num">
                                                {fmtNum(formatter, ci.value)}
                                            </span>
                                        </button>
                                    ))}
                            </div>
                        )}
                    </Panel>
                    {data.companyQuotedWork && (
                        <Panel
                            className="dir-company-quotes"
                            title={
                                <span className="dir-title-with-tip">
                                    <span className="v-icon-tile is-sm">
                                        <FileText
                                            size={17}
                                            aria-hidden="true"
                                        />
                                    </span>
                                    {t(
                                        'Company reporting period · Quoted work',
                                    )}
                                    <HelpTip label={t('Quoted work')}>
                                        {t(
                                            'Includes non-draft proposals with quoted lines created in these dates. Values exclude tax.',
                                        )}
                                    </HelpTip>
                                </span>
                            }
                            description={
                                data.companyQuotedWork.period
                                    ? `${formatter.date(data.companyQuotedWork.period.start)} – ${formatter.date(data.companyQuotedWork.period.end)}`
                                    : t('Reporting year not set')
                            }
                            actions={
                                !data.companyQuotedWork.period &&
                                data.companyQuotedWork.setupHref ? (
                                    <Link
                                        className="dir-link"
                                        href={data.companyQuotedWork.setupHref}
                                    >
                                        {t('Set reporting year')}
                                    </Link>
                                ) : undefined
                            }
                        >
                            {data.companyQuotedWork.period &&
                                (data.companyQuotedWork.totals === null ? (
                                    <p className="dir-muted">
                                        {t('Quoted work unavailable')}
                                    </p>
                                ) : data.companyQuotedWork.totals.length ===
                                  0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No qualifying proposals in this period.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="dir-feed">
                                        {data.companyQuotedWork.totals.map(
                                            (row) => (
                                                <div
                                                    className="dir-feed-row"
                                                    key={row.currency}
                                                >
                                                    <div className="dir-feed-main">
                                                        <strong>
                                                            {row.currency}
                                                        </strong>
                                                        <small>
                                                            {t(
                                                                ':count proposals',
                                                                {
                                                                    count: formatter.number(
                                                                        row.proposals,
                                                                    ),
                                                                },
                                                            )}
                                                        </small>
                                                    </div>
                                                    <span className="dir-num">
                                                        {row.quotedValue ===
                                                        null
                                                            ? t(
                                                                  'Quoted value unavailable',
                                                              )
                                                            : `${formatter.decimal(row.quotedValue)} ${row.currency}`}
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                ))}
                        </Panel>
                    )}
                    {onTrackObjectives.length > 0 && (
                        <Panel
                            className="dir-overview-ontrack"
                            title={t('On track objectives')}
                            actions={
                                <Link
                                    className="dir-link"
                                    href={linkTo('okrs')}
                                >
                                    {t('Show all :count', {
                                        count: formatter.number(
                                            onTrackObjectives.length,
                                        ),
                                    })}
                                </Link>
                            }
                        >
                            <div className="dir-feed">
                                {onTrackObjectives.slice(0, 2).map((obj) => (
                                    <button
                                        key={obj.id}
                                        type="button"
                                        className="dir-feed-row"
                                        onClick={() =>
                                            onOpenRecord('okrs', obj.id)
                                        }
                                    >
                                        <PersonAvatar
                                            id={obj.ownerId}
                                            name={obj.ownerName}
                                            size={24}
                                        />
                                        <div className="dir-feed-main">
                                            <strong>{obj.title}</strong>
                                            <small className="dir-num">
                                                {t(':progress complete', {
                                                    progress: formatter.percent(
                                                        obj.progress / 100,
                                                    ),
                                                })}
                                            </small>
                                        </div>
                                        <StatusPill status={obj.status} />
                                    </button>
                                ))}
                            </div>
                        </Panel>
                    )}
                </div>
            </div>
            {plan && (plan.mission || plan.vision) && (
                <Panel aria-label={t('Mission and vision')}>
                    <div className="dir-mvv-strip">
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">
                                <Compass size={13} aria-hidden="true" />{' '}
                                {t('Mission')}
                                <HelpTip label={t('Mission')}>
                                    {t(
                                        'Why this organisation exists and who it serves.',
                                    )}
                                </HelpTip>
                            </span>
                            <p>{plan.mission || plan.intent}</p>
                        </div>
                        {plan.vision && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">
                                    {t('Vision')}
                                    <HelpTip label={t('Vision')}>
                                        {t(
                                            'What success looks like at the end of this multi-year plan.',
                                        )}
                                    </HelpTip>
                                </span>
                                <p>{plan.vision}</p>
                            </div>
                        )}
                        {plan.values.length > 0 && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">
                                    {t('Values')}
                                </span>
                                <div className="dir-pills">
                                    {plan.values.map((v) => (
                                        <span key={v} className="dir-badge">
                                            {v}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </Panel>
            )}
        </div>
    );
}
